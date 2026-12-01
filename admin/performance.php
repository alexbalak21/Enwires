<?php
// Performance: the HTML page cache (includes/page-cache.php). Switch it on or off, empty it, or
// rebuild every page now so the first visitor of each page is as fast as the next ones.
require_once __DIR__ . '/includes/auth.php';
admin_require_login();
require_once __DIR__ . '/includes/blocks-store.php';

function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function fmt($b) { return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(0, round($b / 1024)) . ' KB'; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf()) {
        $_SESSION['pf_flash'] = ['error', 'Your session expired — please try again.'];
    } else {
        $a = $_POST['action'] ?? '';
        if ($a === 'purge') {
            enw_cache_purge();
            $_SESSION['pf_flash'] = ['success', 'Cache emptied. Pages are rebuilt as they are visited (or press "Rebuild all").'];
        } elseif ($a === 'toggle') {
            $on = !empty($_POST['enabled']);
            $_SESSION['pf_flash'] = enw_cache_set_enabled($on)
                ? ['success', $on ? 'Page cache switched on.' : 'Page cache switched off. Every page is rendered on each visit.']
                : ['error', 'Could not write data/cache-settings.json (is data/ writable?).'];
        }
    }
    header('Location: performance.php');
    exit;
}
$flash = $_SESSION['pf_flash'] ?? null;
unset($_SESSION['pf_flash']);

// Every address a visitor can open: published pages, in every language.
$urls = [];
foreach (enw_pages_all() as $key => $p) {
    if (!$p['url'] || $p['status'] !== 'published') continue;
    foreach (enw_page_langs() as $l) {
        $urls[] = ['label' => $p['label'] . ' (' . strtoupper($l) . ')', 'path' => '/' . enw_lang_prefix($l) . (enw_page_slug_for($key, $l) ?? '')];
    }
}
$st = enw_cache_stats();
$on = enw_cache_enabled();
$pageTitle = 'Performance';
require __DIR__ . '/includes/layout-header.php';
?>
<a href="pages.php" class="back-link">&larr; Back to pages</a>
<h1>Performance</h1>
<p class="subtitle">The page cache saves each page as a ready-made HTML file, so visitors do not wait for the server to build it every time.</p>

<?php if ($flash): ?><div class="alert alert-<?php echo h($flash[0]); ?>"><?php echo h($flash[1]); ?></div><?php endif; ?>

<div class="panel">
  <h2>Page cache: <?php echo $on ? 'on' : 'off'; ?></h2>
  <p><?php echo (int) $st['files']; ?> page<?php echo $st['files'] === 1 ? '' : 's'; ?> cached (<?php echo h(fmt($st['bytes'])); ?>)<?php echo $st['newest'] ? ', last built ' . h(date('Y-m-d H:i', $st['newest'])) : ''; ?>.</p>
  <form method="post" style="display:inline;">
    <?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="enabled" value="<?php echo $on ? '' : '1'; ?>">
    <button type="submit" class="btn-secondary"><?php echo $on ? 'Switch off' : 'Switch on'; ?></button>
  </form>
  <form method="post" style="display:inline;">
    <?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="purge">
    <button type="submit" class="btn-secondary">Empty the cache</button>
  </form>
  <button type="button" class="btn-primary" id="pf-rebuild" <?php echo $on ? '' : 'disabled'; ?>>Rebuild all (<?php echo count($urls); ?> pages)</button>
  <div class="vd-progress" id="pf-progress" hidden style="margin-top:10px"><div class="vd-bar"><span id="pf-bar"></span></div><span id="pf-msg" class="field-hint"></span></div>
</div>

<div class="panel">
  <h2>How it works</h2>
  <ul>
    <li>The first visit to a page builds it and saves a copy in <code>data/cache/</code>; the next visits are served from that copy.</li>
    <li><strong>Every save in the admin empties the cache</strong> (pages, blocks, header &amp; footer, translations, redirects, block designs), so visitors never see old content.</li>
    <li>The contact form, addresses with a query string (<code>?utm_source=…</code>), drafts, previews and the admin are never cached.</li>
    <li>After uploading new <strong>PHP code</strong> by FTP, press <em>Empty the cache</em> (changed content files and CSS are detected automatically).</li>
    <li>Browsers re-check the page on each visit and get a tiny “not modified” answer when nothing changed.</li>
  </ul>
</div>

<script>
(function () {
  var urls = <?php echo json_encode($urls, JSON_UNESCAPED_SLASHES); ?>;
  var token = <?php echo json_encode(enw_cache_token()); ?>;
  var btn = document.getElementById('pf-rebuild'), prog = document.getElementById('pf-progress'), bar = document.getElementById('pf-bar'), msg = document.getElementById('pf-msg');
  btn.addEventListener('click', function () {
    btn.disabled = true; prog.hidden = false; var done = 0, built = 0, failed = [];
    // Each page is requested with the secret header, which makes the server render it fresh and keep the copy.
    function next(i) {
      if (i >= urls.length) {
        bar.style.width = '100%';
        msg.textContent = built + ' built' + (failed.length ? ', ' + failed.length + ' failed: ' + failed.join(', ') : '') + '. Reloading…';
        setTimeout(function () { location.reload(); }, 1200); return;
      }
      msg.textContent = 'Building ' + urls[i].label + '…';
      fetch(urls[i].path, { headers: { 'X-Enwires-Rebuild': token }, credentials: 'omit', cache: 'no-store', redirect: 'manual' })
        .then(function (r) { if (r.headers.get('X-Enwires-Cache') === 'MISS') built++; else if (!r.ok && r.type !== 'opaqueredirect') failed.push(urls[i].label); })
        .catch(function () { failed.push(urls[i].label); })
        .then(function () { done++; bar.style.width = Math.round(done / urls.length * 100) + '%'; next(i + 1); });
    }
    next(0);
  });
})();
</script>
<?php require __DIR__ . '/includes/layout-footer.php'; ?>
