<?php
// Footer content comes from the admin: /admin/layout.php
$L = enw_layout();
$F = $L['footer'];
?>
<footer class="border-t border-line bg-charcoal">
  <div class="wrap flex flex-wrap items-center justify-between gap-5 px-6 py-8 text-[.9rem] text-ink-dim">
    <?php if ($F['location'] !== ''): ?>
    <span><?php echo htmlspecialchars($F['location']); ?></span>
    <?php endif; ?>
    <?php if ($F['email'] !== ''): ?>
    <a class="no-underline hover:text-ink" href="mailto:<?php echo enw_attr($F['email']); ?>"><?php echo htmlspecialchars($F['email']); ?></a>
    <?php endif; ?>
    <?php if ($F['nav']): ?>
    <nav class="flex gap-[18px]">
      <?php foreach ($F['nav'] as $item): ?>
        <?php if (!enw_nav_visible($item)) continue; ?>
        <a class="mr-[18px] no-underline last:mr-0 hover:text-ink" href="<?php echo enw_attr(enw_nav_href($item)); ?>"<?php echo enw_nav_target($item); ?>><?php echo enw_rich(enw_nav_label($item)); ?></a>
      <?php endforeach; ?>
    </nav>
    <?php endif; ?>
  </div>
  <?php if (!empty($F['badge'])): ?>
  <div class="wrap px-6 pb-5">
    <img src="<?php echo enw_img_src($F['badge']); ?>" alt="<?php echo enw_attr($F['badge_alt']); ?>" width="260" height="157" loading="lazy" class="block h-16 w-auto">
  </div>
  <?php endif; ?>
  <?php if ($F['copyright'] !== ''): ?>
  <div class="wrap px-6 pb-7 text-[.78rem] text-[#8B8A8C]">
    <span><?php echo str_replace('{year}', SITE_YEAR, enw_rich($F['copyright'])); ?></span>
  </div>
  <?php endif; ?>
</footer>

<script src="<?php echo ASSETS_URL; ?>assets/js/main.js?v=<?php echo (int) @filemtime(dirname(__DIR__) . '/assets/js/main.js'); ?>"></script>
</body>
</html>
