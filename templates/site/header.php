<?php
$navLabel = function (string $key) use ($texts): string {
    $p = \Enwires\Service\Pages::get($key);
    return $texts['nav'][$key] ?? ($p['label'] ?? $key);
};
?>
<header class="sticky top-0 z-50 border-b border-line bg-charcoal/92 backdrop-blur-[6px]">
  <div class="wrap flex h-[76px] items-center justify-between">
    <a class="flex items-center gap-3 no-underline" href="<?= enw_e(\Enwires\Render\Urls::home($lang)) ?>">
      <?php if ($site['logo'] !== ''): ?>
      <img src="<?= enw_img($site['logo']) ?>" alt="<?= enw_e($texts['logo_alt']) ?>" class="h-[34px] w-auto">
      <?php endif; ?>
      <?php if (!empty($site['wordmark'])): ?>
      <img src="<?= enw_img($site['wordmark']) ?>" alt="<?= enw_e($site['name']) ?>" class="h-[28px] w-auto max-[720px]:h-[22px]">
      <?php else: ?>
      <span class="flex flex-col leading-[1.1]">
        <span class="font-display text-[1.2rem] font-bold tracking-[.02em] text-red"><?= enw_e($site['name']) ?></span>
        <?php if ($texts['tagline'] !== ''): ?><span class="text-[.68rem] text-ink-dim"><?= enw_rich($texts['tagline']) ?></span><?php endif; ?>
      </span>
      <?php endif; ?>
    </a>

    <button class="hidden flex-col gap-[5px] cursor-pointer border-0 bg-transparent p-2 max-[720px]:flex" id="navToggle" aria-expanded="false" aria-controls="siteNav" aria-label="<?= enw_e($texts['toggle_aria']) ?>">
      <span class="block h-0.5 w-[22px] bg-ink"></span><span class="block h-0.5 w-[22px] bg-ink"></span><span class="block h-0.5 w-[22px] bg-ink"></span>
    </button>

    <nav class="flex gap-7 max-[720px]:absolute max-[720px]:inset-x-0 max-[720px]:top-[76px] max-[720px]:max-h-0 max-[720px]:flex-col max-[720px]:gap-0 max-[720px]:overflow-hidden max-[720px]:border-b max-[720px]:border-line max-[720px]:bg-charcoal max-[720px]:[&.is-open]:max-h-[340px]" id="siteNav" aria-label="Main">
      <?php foreach ($site['nav'] as $k): $p = \Enwires\Service\Pages::get($k); if (!$p || !\Enwires\Service\Pages::isLive($p) || !$p['has_url']) continue; $active = ($k === $pageKey); ?>
        <a href="<?= enw_e(\Enwires\Render\Urls::path($k, $lang)) ?>"<?= $active ? ' aria-current="page"' : '' ?> class="border-b-2 px-0.5 py-1.5 text-[.95rem] no-underline transition-colors duration-150 max-[720px]:border-l-2 max-[720px]:px-6 max-[720px]:py-4 <?= $active ? 'border-red text-ink max-[720px]:border-b-line max-[720px]:border-l-red' : 'border-transparent text-ink-dim hover:text-ink' ?>"><?= enw_rich($navLabel($k)) ?></a>
      <?php endforeach; ?>

      <?php if ($site['show_lang_switch'] && count($languages) > 1): ?>
      <span class="ml-2 flex items-center gap-1.5 border-l border-line pl-[18px] max-[720px]:ml-0 max-[720px]:gap-4 max-[720px]:border-l-0 max-[720px]:border-t max-[720px]:px-[18px] max-[720px]:py-1.5">
        <?php foreach ($languages as $code => $meta): ?>
          <?php if ($code === $lang): ?>
            <span class="px-2 py-1 text-[.82rem] font-semibold text-red" aria-current="true"><?= enw_e($meta['label']) ?></span>
          <?php else: $to = ($page['has_url'] && \Enwires\Service\Pages::isLive($page)) ? \Enwires\Render\Urls::path($pageKey, $code) : \Enwires\Render\Urls::home($code); ?>
            <a class="lang-frame relative rounded-[2px] border-b-2 border-transparent px-2 py-1 font-body text-[.82rem] text-ink-dim no-underline transition-colors duration-150 hover:text-ink focus-visible:text-ink max-[720px]:border-l-2 max-[720px]:px-6 max-[720px]:py-4" href="<?= enw_e($to) ?>" hreflang="<?= enw_e($meta['html_lang']) ?>" lang="<?= enw_e($meta['html_lang']) ?>"><?= enw_e($meta['label']) ?></a>
          <?php endif; ?>
        <?php endforeach; ?>
      </span>
      <?php endif; ?>
    </nav>
  </div>
</header>
