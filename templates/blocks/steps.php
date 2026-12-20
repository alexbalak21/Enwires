<?php $imgs = array_values(array_filter($f['images'], fn($i) => $i['src'] !== '')); $n = count($imgs); ?>
<section class="band <?= enw_band($f['bg']) ?>"<?= enw_block_attrs($b) ?>>
  <div class="wrap split reveal">
    <div>
      <h2 class="text-[1.5rem]"><?= enw_rich($f['heading']) ?></h2>
      <ul class="m-0 list-none p-0">
        <?php foreach ($f['steps'] as $step): ?>
        <li class="border-t border-line py-[18px] text-ink-dim last:border-b"><strong class="text-ink"><?= enw_rich($step['title']) ?></strong> <?= enw_rich($step['text']) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div>
      <?php foreach ($imgs as $i => $img): ?>
      <img src="<?= enw_img($img['src']) ?>" alt="<?= enw_e($img['alt']) ?>" class="border border-line<?= $i < $n - 1 ? ' mb-3' : '' ?>">
      <?php endforeach; ?>
    </div>
  </div>
</section>
