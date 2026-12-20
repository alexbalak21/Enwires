<section class="band <?= enw_band($f['bg']) ?>"<?= enw_block_attrs($b) ?>>
  <div class="wrap reveal text-left">
    <h2 class="text-[1.6rem]"><?= enw_rich($f['heading']) ?></h2>
    <?php if ($f['text'] !== ''): ?><p class="text-ink-dim"><?= enw_rich($f['text']) ?></p><?php endif; ?>
    <?php if ($f['button'] !== ''): ?><a href="<?= enw_href($f['button_link']) ?>" class="btn btn-primary"><?= enw_rich($f['button']) ?></a><?php endif; ?>
  </div>
</section>
