<section class="band <?= enw_band($f['bg']) ?>"<?= enw_block_attrs($b) ?>>
  <div class="wrap reveal">
    <div class="section-head">
      <h2><?= enw_rich($f['heading']) ?></h2>
      <?php if ($f['text'] !== ''): ?><p><?= enw_rich($f['text']) ?></p><?php endif; ?>
    </div>
    <?php if ($f['image']['src'] !== ''): ?>
    <div>
      <figure class="relative m-0">
        <img class="h-auto w-full" src="<?= enw_img($f['image']['src']) ?>" alt="<?= enw_e($f['image']['alt']) ?>">
        <?php if ($f['image']['caption'] !== ''): ?><figcaption class="mt-3.5 text-[.92rem] text-ink-on-paper-dim"><?= enw_rich($f['image']['caption']) ?></figcaption><?php endif; ?>
      </figure>
    </div>
    <?php endif; ?>
  </div>
</section>
