<?php $imgs = array_values(array_filter($f['images'], fn($i) => $i['src'] !== '')); $imgCount = count($imgs); ?>
<section class="band <?php echo enw_band($f['bg']); ?>"<?php echo enw_block_attrs($b); ?>>
  <div class="wrap split reveal">
    <div>
      <h2 class="text-[1.5rem]"><?php echo enw_rich($f['heading']); ?></h2>
      <ul class="m-0 list-none p-0">
        <?php foreach ($f['steps'] as $step): ?>
        <li class="border-t border-line py-[18px] text-ink-dim last:border-b"><strong class="text-ink"><?php echo enw_rich($step['title']); ?></strong> <?php echo enw_rich($step['text']); ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div>
      <?php foreach ($imgs as $i => $img): ?>
      <img src="<?php echo enw_img_src($img['src']); ?>" alt="<?php echo enw_attr($img['alt']); ?>" class="border border-line<?php echo ($i < $imgCount - 1) ? ' mb-3' : ''; ?>">
      <?php endforeach; ?>
    </div>
  </div>
</section>
