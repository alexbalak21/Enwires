<section class="band <?php echo enw_band($f['bg']); ?><?php echo $f['tight_bottom'] ? ' pb-0' : ''; ?>"<?php echo enw_block_attrs($b); ?>>
  <div class="wrap reveal">
    <div class="section-head">
      <h2><?php echo enw_rich($f['heading']); ?></h2>
      <?php if ($f['text'] !== ''): ?><p><?php echo enw_rich($f['text']); ?></p><?php endif; ?>
    </div>
  </div>
  <div class="flex gap-0.5 overflow-x-auto">
    <?php foreach ($f['images'] as $img): ?>
      <?php if ($img['src'] === '') continue; ?>
    <img class="h-[220px] w-1/5 min-w-[180px] flex-[1_0_180px] object-cover grayscale-[15%]" src="<?php echo enw_img_src($img['src']); ?>" alt="<?php echo enw_attr($img['alt']); ?>" loading="lazy">
    <?php endforeach; ?>
  </div>
</section>
