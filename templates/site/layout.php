<?php /** @var array $ctx-like vars extracted: lang, langMeta, languages, site, texts, pageKey, page, title, description, keywords, noindex, canonical, alternates, xdefault, ogImage, year, preview, body */ ?>
<!DOCTYPE html>
<html lang="<?= enw_e($langMeta['html_lang']) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= enw_e($title) ?></title>
<meta name="description" content="<?= enw_e($description) ?>">
<meta name="keywords" content="<?= enw_e($keywords) ?>">
<meta name="robots" content="<?= $noindex ? 'noindex, follow' : 'index, follow' ?>">
<meta name="author" content="Enwires">
<?php if (!$noindex): ?>
<link rel="canonical" href="<?= enw_e($canonical) ?>">
<?php foreach ($alternates as $hl => $url): ?>
<link rel="alternate" hreflang="<?= enw_e($hl) ?>" href="<?= enw_e($url) ?>">
<?php endforeach; ?>
<link rel="alternate" hreflang="x-default" href="<?= enw_e($xdefault) ?>">
<?php endif; ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= enw_e($site['name']) ?>">
<meta property="og:title" content="<?= enw_e($title) ?>">
<meta property="og:description" content="<?= enw_e($description) ?>">
<meta property="og:url" content="<?= enw_e($canonical) ?>">
<meta property="og:image" content="<?= enw_e($ogImage) ?>">
<meta property="og:locale" content="<?= enw_e($langMeta['og_locale']) ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= enw_e($title) ?>">
<meta name="twitter:description" content="<?= enw_e($description) ?>">
<meta name="twitter:image" content="<?= enw_e($ogImage) ?>">
<link rel="preload" href="/assets/fonts/inter-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= enw_e(enw_asset('css/tailwind.css')) ?>">
<link rel="icon" type="image/svg+xml" href="/assets/img/enwires-logo.svg">
<link rel="alternate icon" href="/assets/img/logo.png">
<link rel="apple-touch-icon" href="/assets/img/logo.png">
<?php if ($pageKey === 'home' && !$noindex): ?>
<script type="application/ld+json"><?= json_encode([
    '@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $site['name'],
    'url' => \Enwires\Config::get('site_url') . '/', 'logo' => \Enwires\Config::get('site_url') . '/assets/img/logo.png',
    'email' => $site['email'], 'address' => $site['location'],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?php endif; ?>
</head>
<body<?= $langMeta['justify'] ? ' class="justify-text"' : '' ?>>
<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-[60] focus:bg-charcoal focus:p-3 focus:text-ink">Skip to content</a>
<?= \Enwires\Render\View::render('site/header', get_defined_vars()) ?>
<main id="main">
<?= $body ?>
</main>
<?= \Enwires\Render\View::render('site/footer', get_defined_vars()) ?>
<script src="<?= enw_e(enw_asset('js/main.js')) ?>" defer></script>
</body>
</html>
