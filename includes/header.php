<?php
require_once __DIR__ . '/config.php';

// Header / footer content (brand, links, ...) comes from the admin: /admin/layout.php
$L = enw_layout();

// Which page is being shown: set by router.php (or the admin live preview).
$pageKey  = enw_current_page_key();
$pageSlug = enw_page_slug($pageKey);

// Remember whatever language is actually being shown on this page — whether
// that's from browser-language detection, a manual click on the language
// switcher, or a direct/shared link to a specific language URL. This is
// what includes/language-detect.php checks on a later visit to "/", so a
// manual choice always wins over the original auto-detection.
if (!headers_sent() && !defined('ENWIRES_PREVIEW')) {
    setcookie('enwires_lang', CURRENT_LANG, time() + 60 * 60 * 24 * 365, '/');
}

// Per-page SEO values, with sane fallbacks. Set $pageTitle / $pageDescription /
// $pageKeywords / $pageImage before including this file to override.
// Set $pageNoindex = true for pages that must stay out of search results (404).
$metaDescription = isset($pageDescription) ? $pageDescription : DEFAULT_DESCRIPTION;
$metaKeywords    = isset($pageKeywords) ? $pageKeywords : DEFAULT_KEYWORDS;
$brandName       = $L['brand']['name'];
$brandLine       = $brandName . ($L['brand']['tagline'] !== '' ? ' — ' . $L['brand']['tagline'] : '');
$metaTitle       = isset($pageTitle) ? $pageTitle . ' · ' . $brandLine : $brandLine;
$noindex         = !empty($pageNoindex);

// This page's URL in every language, for the canonical link and the hreflang
// alternate tags (both need root-absolute, full URLs). Clean URLs: /product, /fr/product ...
$alternateUrls = [];
foreach ($GLOBALS['LANGUAGES'] as $code => $meta) {
    $alternateUrls[$code] = rtrim(SITE_URL, '/') . '/' . $meta['prefix'] . (enw_page_slug_for($pageKey, $code) ?? '');
}
$canonicalUrl = $alternateUrls[CURRENT_LANG];
$ogImage      = rtrim(SITE_URL, '/') . '/' . (isset($pageImage) ? $pageImage : 'assets/img/bottles.jpg');
?>
<!DOCTYPE html>
<html lang="<?php echo $GLOBALS['LANGUAGES'][CURRENT_LANG]['html_lang']; ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo htmlspecialchars($metaTitle); ?></title>

<!-- Core SEO -->
<meta name="description" content="<?php echo htmlspecialchars($metaDescription); ?>">
<meta name="keywords" content="<?php echo htmlspecialchars($metaKeywords); ?>">
<meta name="robots" content="<?php echo $noindex ? 'noindex, follow' : 'index, follow'; ?>">
<meta name="author" content="Enwires">
<?php if (!$noindex): ?>
<link rel="canonical" href="<?php echo htmlspecialchars($canonicalUrl); ?>">

<!-- hreflang: tells search engines which language/URL to show for each visitor -->
<?php foreach ($alternateUrls as $code => $url): ?>
<link rel="alternate" hreflang="<?php echo $GLOBALS['LANGUAGES'][$code]['html_lang']; ?>" href="<?php echo htmlspecialchars($url); ?>">
<?php endforeach; ?>
<link rel="alternate" hreflang="x-default" href="<?php echo htmlspecialchars($alternateUrls['en']); ?>">
<?php endif; ?>

<!-- Open Graph (Facebook, LinkedIn, etc.) -->
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?php echo htmlspecialchars($brandName); ?>">
<meta property="og:title" content="<?php echo htmlspecialchars($metaTitle); ?>">
<meta property="og:description" content="<?php echo htmlspecialchars($metaDescription); ?>">
<meta property="og:url" content="<?php echo htmlspecialchars($canonicalUrl); ?>">
<meta property="og:image" content="<?php echo htmlspecialchars($ogImage); ?>">
<meta property="og:locale" content="<?php echo $GLOBALS['LANGUAGES'][CURRENT_LANG]['og_locale']; ?>">

<!-- Twitter Card -->
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?php echo htmlspecialchars($metaTitle); ?>">
<meta name="twitter:description" content="<?php echo htmlspecialchars($metaDescription); ?>">
<meta name="twitter:image" content="<?php echo htmlspecialchars($ogImage); ?>">

<link rel="preload" href="<?php echo ASSETS_URL; ?>assets/fonts/inter-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?php echo ASSETS_URL; ?>assets/css/tailwind.css?v=<?php echo (int) @filemtime(dirname(__DIR__) . '/assets/css/tailwind.css'); ?>">
<link rel="icon" type="image/svg+xml" href="<?php echo ASSETS_URL; ?>assets/img/enwires-logo.svg">
<link rel="alternate icon" href="<?php echo ASSETS_URL; ?>assets/img/logo.png">
<link rel="apple-touch-icon" href="<?php echo ASSETS_URL; ?>assets/img/logo.png">
</head>
<body<?php echo enw_language_justify(CURRENT_LANG) ? ' class="justify-text"' : ''; ?>>

<header class="sticky top-0 z-50 border-b border-line bg-charcoal/92 backdrop-blur-[6px]">
  <div class="wrap flex h-[76px] items-center justify-between">
    <a class="flex items-center gap-3 no-underline" href="<?php echo PAGE_BASE; ?>">
      <?php if ($L['brand']['logo'] !== ''): ?>
      <img src="<?php echo enw_img_src($L['brand']['logo']); ?>" alt="<?php echo enw_attr($L['brand']['logo_alt']); ?>" class="h-[34px] w-auto">
      <?php endif; ?>
      <?php if (!empty($L['brand']['wordmark'])): ?>
      <img src="<?php echo enw_img_src($L['brand']['wordmark']); ?>" alt="<?php echo enw_attr($brandName); ?>" class="h-[28px] w-auto max-[720px]:h-[22px]">
      <?php else: ?>
      <span class="flex flex-col leading-[1.1]">
        <span class="font-display text-[1.2rem] font-bold tracking-[.02em] text-red"><?php echo htmlspecialchars($brandName); ?></span>
        <?php if ($L['brand']['tagline'] !== ''): ?>
        <span class="text-[.68rem] text-ink-dim"><?php echo enw_rich($L['brand']['tagline']); ?></span>
        <?php endif; ?>
      </span>
      <?php endif; ?>
    </a>

    <button class="hidden flex-col gap-[5px] cursor-pointer border-0 bg-transparent p-2 max-[720px]:flex" id="navToggle" aria-expanded="false" aria-controls="siteNav" aria-label="<?php echo enw_attr($L['toggle_aria'] !== '' ? $L['toggle_aria'] : 'Menu'); ?>">
      <span class="block h-0.5 w-[22px] bg-ink"></span><span class="block h-0.5 w-[22px] bg-ink"></span><span class="block h-0.5 w-[22px] bg-ink"></span>
    </button>

    <nav class="flex gap-7 max-[720px]:absolute max-[720px]:inset-x-0 max-[720px]:top-[76px] max-[720px]:max-h-0 max-[720px]:flex-col max-[720px]:gap-0 max-[720px]:overflow-hidden max-[720px]:border-b max-[720px]:border-line max-[720px]:bg-charcoal max-[720px]:[&.is-open]:max-h-[340px]" id="siteNav">
      <?php foreach ($L['nav'] as $item): ?>
        <?php if (!enw_nav_visible($item)) continue; ?>
        <?php $isActive = ($item['kind'] === 'page' && $item['page'] === $pageKey); ?>
        <a href="<?php echo enw_attr(enw_nav_href($item)); ?>" class="border-b-2 px-0.5 py-1.5 text-[.95rem] no-underline transition-colors duration-150 max-[720px]:border-l-2 max-[720px]:px-6 max-[720px]:py-4 <?php echo $isActive ? 'border-red text-ink max-[720px]:border-b-line max-[720px]:border-l-red' : 'border-transparent text-ink-dim hover:text-ink'; ?>"<?php echo enw_nav_target($item); ?>><?php echo enw_rich(enw_nav_label($item)); ?></a>
      <?php endforeach; ?>

      <?php if ($L['show_lang_switch']): ?>
      <span class="ml-2 flex items-center gap-1.5 border-l border-line pl-[18px] max-[720px]:ml-0 max-[720px]:gap-4 max-[720px]:border-l-0 max-[720px]:border-t max-[720px]:px-[18px] max-[720px]:py-1.5">
        <?php foreach ($GLOBALS['LANGUAGES'] as $code => $meta): ?>
          <?php if ($code === CURRENT_LANG): ?>
            <span class="px-2 py-1 text-[.82rem] font-semibold text-red" aria-current="true"><?php echo $meta['label']; ?></span>
          <?php else: ?>
            <a class="lang-frame relative rounded-[2px] border-b-2 border-transparent px-2 py-1 font-body text-[.82rem] text-ink-dim no-underline transition-colors duration-150 hover:text-ink focus-visible:text-ink max-[720px]:border-l-2 max-[720px]:px-6 max-[720px]:py-4" href="/set-lang.php?lang=<?php echo urlencode($code); ?>&amp;to=<?php echo urlencode($pageKey); ?>" hreflang="<?php echo $meta['html_lang']; ?>" lang="<?php echo $meta['html_lang']; ?>"><?php echo $meta['label']; ?></a>
          <?php endif; ?>
        <?php endforeach; ?>
      </span>
      <?php endif; ?>
    </nav>
  </div>
</header>
