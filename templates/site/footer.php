<footer class="border-t border-line bg-charcoal">
  <div class="wrap flex flex-wrap items-center justify-between gap-5 px-6 py-8 text-[.9rem] text-ink-dim">
    <?php if ($site['location'] !== ''): ?><span><?= enw_e($site['location']) ?></span><?php endif; ?>
    <?php if ($site['email'] !== ''): ?><a class="no-underline hover:text-ink" href="mailto:<?= enw_e($site['email']) ?>"><?= enw_e($site['email']) ?></a><?php endif; ?>
    <?php $fn = array_filter($site['footer_nav'], fn($k) => ($p = \Enwires\Service\Pages::get($k)) && \Enwires\Service\Pages::isLive($p) && $p['has_url']); ?>
    <?php if ($fn): ?>
    <nav class="flex gap-[18px]" aria-label="Footer">
      <?php foreach ($fn as $k): $p = \Enwires\Service\Pages::get($k); ?>
        <a class="mr-[18px] no-underline last:mr-0 hover:text-ink" href="<?= enw_e(\Enwires\Render\Urls::path($k, $lang)) ?>"><?= enw_rich($texts['nav'][$k] ?? $p['label']) ?></a>
      <?php endforeach; ?>
    </nav>
    <?php endif; ?>
  </div>
  <?php if (!empty($site['badge'])): ?>
  <div class="wrap px-6 pb-5">
    <img src="<?= enw_img($site['badge']) ?>" alt="<?= enw_e($texts['badge_alt']) ?>" width="260" height="157" loading="lazy" class="block h-16 w-auto">
  </div>
  <?php endif; ?>
  <?php if ($texts['copyright'] !== ''): ?>
  <div class="wrap px-6 pb-7 text-[.78rem] text-[#8B8A8C]"><span><?= str_replace('{year}', (string) $year, enw_rich($texts['copyright'])) ?></span></div>
  <?php endif; ?>
</footer>
