#!/usr/bin/env bash
# End-to-end test over real HTTP. Usage: tests/http.sh /path/to/legacy-export   (a folder with content/ and data/)
# Works on a temporary copy of the project, so nothing in your working tree is touched.
set -u
LEGACY="${1:?Usage: tests/http.sh <legacy export folder>}"
SRC="$(cd "$(dirname "$0")/.." && pwd)"
W="$(mktemp -d)"; cp -r "$SRC" "$W/app"; cd "$W/app"; rm -rf storage/* public/_site public/sitemap.xml public/robots.txt public/assets/img/uploads
PORT=$((20000 + RANDOM % 20000)); B="http://127.0.0.1:$PORT"
export ENW_STORAGE="$W/app/storage" ENW_INSECURE_COOKIE=1 ENW_SITE_URL="$B"
php bin/console migrate >/dev/null && php bin/console import "$LEGACY" >/dev/null && php bin/console build >/dev/null
php bin/console user:create admin@test.local "Tester" "correct-horse-battery" admin >/dev/null
php -S 127.0.0.1:$PORT -t public infra/dev-router.php >"$W/server.log" 2>&1 & SRV=$!
trap 'kill $SRV 2>/dev/null; rm -rf "$W"' EXIT
sleep 1
PASS=0; FAIL=0; CJ="$W/cj"
ok(){ PASS=$((PASS+1)); echo "  ok   $1"; }
bad(){ FAIL=$((FAIL+1)); echo "  FAIL $1 ${2:-}"; }
code(){ curl -s -o /dev/null -w '%{http_code}' "$@"; }
check(){ [ "$2" = "$3" ] && ok "$1" || bad "$1" "(expected $3, got $2)"; }
contains(){ grep -q -- "$3" <<<"$2" && ok "$1" || bad "$1" "(missing: $3)"; }
csrf(){ curl -s -b "$CJ" -c "$CJ" "$B$1" | grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }

echo "Public routes"
for u in / /product /contact /fr/ /fr/product /zh/contact /ja/ /sitemap.xml /robots.txt; do check "GET $u" "$(code $B$u)" 200; done
check "unknown page is 404" "$(code $B/nope)" 404
check "unknown page in French is 404" "$(code $B/fr/nope)" 404
check "missing image is 404" "$(code $B/assets/img/nope.jpg)" 404
check "build folder is not public" "$(code $B/_site/index.html)" 404
check "storage is not reachable" "$(code $B/storage/app.sqlite)" 404
check "trailing slash redirects" "$(code $B/product/)" 301
check "upper case redirects" "$(code $B/Product)" 301
check "old product.php redirects" "$(code $B/product.php)" 301
check "old /fr/contact.php redirects" "$(code $B/fr/contact.php)" 301
check "old set-lang.php redirects" "$(code "$B/set-lang.php?lang=fr&to=product")" 301
check "language home without slash redirects" "$(code $B/fr)" 301
contains "404 page is the real page" "$(curl -s $B/nope)" "Page not found"
contains "404 page is noindex" "$(curl -s $B/nope)" "noindex"
contains "French page is in French" "$(curl -s $B/fr/product)" '<html lang="fr">'
contains "home has hreflang" "$(curl -s $B/)" 'hreflang="ja"'
contains "language switcher links to the translated URL" "$(curl -s $B/product)" 'href="/fr/product"'
contains "no set-lang.php link remains" "$(curl -s $B/product | grep -c set-lang | sed 's/^/count=/')" 'count=0'
contains "sitemap lists product in French" "$(curl -s $B/sitemap.xml)" "$B/fr/product"

echo "Contact form"
TOK=$(curl -s $B/api/contact/token | sed 's/.*"token":"\([^"]*\)".*/\1/')
check "token endpoint" "$([ -n "$TOK" ] && echo y)" y
check "too-fast submission refused" "$(code -X POST -H 'Accept: application/json' -d "name=A&email=a@b.co&message=hi&page=contact&lang=en&token=$TOK" $B/api/contact)" 422
sleep 4
R=$(curl -s -X POST -H 'Accept: application/json' -d "name=Ada&email=ada@example.com&message=Hello+there&page=contact&lang=fr&token=$TOK" $B/api/contact)
contains "valid submission succeeds with a French message" "$R" '"ok":true'
check "invalid email refused" "$(code -X POST -H 'Accept: application/json' -d 'name=A&email=nope&message=x&page=contact&lang=en' $B/api/contact)" 422
check "empty message refused" "$(code -X POST -H 'Accept: application/json' -d 'name=A&email=a@b.co&message=&page=contact&lang=en' $B/api/contact)" 422
check "cross-site POST refused" "$(code -X POST -H 'Origin: https://evil.example' -d 'name=A&email=a@b.co&message=x' $B/api/contact)" 403
check "forged token refused" "$(code -X POST -H 'Accept: application/json' -d 'name=A&email=a@b.co&message=x&token=1700000000.0000000000000000000000000000000000000000000000000000000000000000' $B/api/contact)" 422
check "no-JS post redirects to ?sent=1" "$(curl -s -o /dev/null -w '%{redirect_url}' -d 'name=Bob&email=bob@example.com&message=Hi&page=contact&lang=en' $B/api/contact)" "$B/contact?sent=1#form"
contains "?sent=1 shows the success message from PHP" "$(curl -s "$B/contact?sent=1")" "Thanks"
check "honeypot looks successful" "$(code -X POST -H 'Accept: application/json' -d 'name=Bot&email=b@b.co&message=x&website=http://spam' $B/api/contact)" 200
for i in 1 2 3 4 5 6; do curl -s -o /dev/null -X POST -d 'name=R&email=r@r.co&message=rate&page=contact&lang=en' $B/api/contact; done
check "rate limit kicks in" "$(code -X POST -H 'Accept: application/json' -d 'name=R&email=r@r.co&message=rate&page=contact&lang=en' $B/api/contact)" 422

echo "Admin: security"
check "admin redirects to login" "$(code $B/admin/)" 302
check "admin pages need login" "$(code $B/admin/pages/home)" 302
check "API needs no session but is not an admin door" "$(code $B/api/nothing)" 404
T=$(csrf /admin/login)
check "login without CSRF token fails (page re-shown)" "$(code -b $CJ -c $CJ -d 'email=admin@test.local&password=correct-horse-battery' $B/admin/login)" 200
for i in 1 2 3 4 5; do curl -s -o /dev/null -b "$CJ" -c "$CJ" -d "_csrf=$T&email=admin@test.local&password=wrong$i" $B/admin/login; done
contains "account locks after 5 failures" "$(curl -s -b $CJ -c $CJ -d "_csrf=$T&email=admin@test.local&password=correct-horse-battery" $B/admin/login)" "Too many attempts"

echo "Admin: editing flow"
php bin/console health >/dev/null 2>&1   # touch nothing; just make sure the CLI runs
sqlite3 storage/app.sqlite "DELETE FROM login_attempts" 2>/dev/null || php -r 'require "src/bootstrap.php"; Enwires\Db::run("DELETE FROM login_attempts");'
rm -f "$CJ"; T=$(csrf /admin/login)
check "login succeeds" "$(code -b $CJ -c $CJ -d "_csrf=$T&email=admin@test.local&password=correct-horse-battery" $B/admin/login)" 303
for u in /admin/ /admin/pages /admin/pages/home "/admin/pages/home?lang=ja" /admin/pages/product/history /admin/pages/product/settings /admin/media /admin/inbox /admin/redirects /admin/site /admin/health /admin/users /admin/preview/home/fr; do check "GET $u" "$(code -b $CJ -c $CJ "$B$u")" 200; done
T=$(csrf /admin/pages)
check "POST without CSRF is refused" "$(code -b $CJ -d 'label=X' $B/admin/pages/new)" 403
curl -s -o /dev/null -b $CJ -c $CJ -d "_csrf=$T&label=About us&slug=about-us" $B/admin/pages/new
HTML=$(curl -s -b $CJ -c $CJ $B/admin/pages/about_us); contains "new page editor opens" "$HTML" "About us"
REV=$(grep -o 'name="revision" value="[0-9]*"' <<<"$HTML" | grep -o '[0-9]*')
check "unpublished page is not public yet" "$(code $B/about-us)" 404
# add a CTA block
curl -s -o /dev/null -b $CJ -c $CJ -d "_csrf=$T&lang=en&revision=$REV&action=add&new_type=cta" $B/admin/pages/about_us
HTML=$(curl -s -b $CJ -c $CJ $B/admin/pages/about_us); REV2=$(grep -o 'name="revision" value="[0-9]*"' <<<"$HTML" | grep -o '[0-9]*')
BID=$(grep -o 'name="order\[\]" value="[^"]*"' <<<"$HTML" | head -1 | sed 's/.*value="//;s/"//')
check "adding a block bumped the revision" "$([ "$REV2" -gt "$REV" ] && echo y)" y
# save text in English with an XSS attempt, then publish
curl -s -o /dev/null -b $CJ -c $CJ --data-urlencode "_csrf=$T" -d "lang=en&revision=$REV2&action=publish" -d "order[]=$BID" -d "blocks[$BID][props][bg]=charcoal" -d "blocks[$BID][props][button_link]=page:home" --data-urlencode "blocks[$BID][i18n][en][heading]=Who we are <script>alert(1)</script><strong>really</strong>" -d "blocks[$BID][i18n][en][button]=Home" $B/admin/pages/about_us
PUB=$(curl -s $B/about-us)
check "published page is public" "$(code $B/about-us)" 200
contains "published text is rendered" "$PUB" "Who we are"
contains "allowed markup survived" "$PUB" "<strong>really</strong>"
check "script was stripped" "$(grep -c '<script>alert' <<<"$PUB")" 0
contains "page appears in the sitemap only if indexable (it is noindex by default)" "$(curl -s $B/sitemap.xml | grep -c about-us | sed 's/^/n=/')" "n=0"
# stale revision => conflict
curl -s -o /dev/null -b $CJ -c $CJ -d "_csrf=$T&lang=en&revision=$REV&action=save" -d "order[]=$BID" --data-urlencode "blocks[$BID][i18n][en][heading]=STALE EDIT" $B/admin/pages/about_us
contains "stale save is refused and shown as an error" "$(curl -s -b $CJ -c $CJ $B/admin/pages/about_us)" "Someone else saved"
check "stale edit did not reach the site" "$(curl -s $B/about-us | grep -c 'STALE EDIT')" 0
# French edit keeps English
HTML=$(curl -s -b $CJ -c $CJ "$B/admin/pages/about_us?lang=fr"); REV3=$(grep -o 'name="revision" value="[0-9]*"' <<<"$HTML" | grep -o '[0-9]*')
curl -s -o /dev/null -b $CJ -c $CJ -d "_csrf=$T&lang=fr&revision=$REV3&action=publish" -d "order[]=$BID" -d "blocks[$BID][props][bg]=charcoal" -d "blocks[$BID][props][button_link]=page:home" --data-urlencode "blocks[$BID][i18n][fr][heading]=Qui nous sommes" $B/admin/pages/about_us
contains "French text is live" "$(curl -s $B/fr/about-us)" "Qui nous sommes"
contains "English text kept" "$(curl -s $B/about-us)" "Who we are"
# history + restore
HIST=$(curl -s -b $CJ -c $CJ $B/admin/pages/about_us/history); contains "history lists versions" "$HIST" "Restore into draft"
VID=$(grep -o '/restore/[0-9]*' <<<"$HIST" | tail -1 | grep -o '[0-9]*')
check "restore works" "$(code -b $CJ -c $CJ -d "_csrf=$T" $B/admin/pages/about_us/restore/$VID)" 303
# slug change => redirect
curl -s -o /dev/null -b $CJ -c $CJ -d "_csrf=$T&label=About us&noindex=1&slug[en]=about&slug[fr]=" $B/admin/pages/about_us/settings
check "new address is live" "$(code $B/about)" 200
check "old address redirects (301)" "$(code $B/about-us)" 301
# archive removes it
curl -s -o /dev/null -b $CJ -c $CJ -d "_csrf=$T&action=archive&redirect_to=home" $B/admin/pages/about_us/settings
check "archived page is gone" "$(code $B/about)" 301
# contact messages in the inbox
contains "inbox shows the message" "$(curl -s -b $CJ -c $CJ $B/admin/inbox)" "Hello there"
echo; echo "$PASS passed, $FAIL failed"; [ $FAIL -eq 0 ]
