<section class="band <?= enw_band($f['bg']) ?><?= $f['tight_bottom'] ? ' pb-0' : '' ?>"<?= enw_block_attrs($b) ?>>
  <div class="wrap reveal">
    <div class="section-head">
      <h2><?= enw_rich($f['heading']) ?></h2>
      <?php if ($f['text'] !== ''): ?><p><?= enw_rich($f['text']) ?></p><?php endif; ?>
    </div>
  </div>
  <div class="flex gap-0.5 overflow-x-auto">
    <?php foreach ($f['images'] as $img): if ($img['src'] === '') continue; ?>
    <img class="h-[220px] w-1/5 min-w-[180px] flex-[1_0_180px] object-cover grayscale-[15%]" src="<?= enw_img($img['src']) ?>" alt="<?= enw_e($img['alt']) ?>" loading="lazy">
    <?php endforeach; ?>
  </div>
</section>
