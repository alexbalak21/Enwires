<section class="band band-charcoal pt-16<?= !empty($f['tight']) ? ' pb-14' : '' ?>"<?= enw_block_attrs($b) ?>>
  <div class="wrap">
    <?php if ($f['eyebrow'] !== ''): ?><p class="mb-3.5 font-display text-[.95rem] text-red"><?= enw_rich($f['eyebrow']) ?></p><?php endif; ?>
    <h1 class="text-[length:clamp(2rem,4.5vw,3.2rem)]<?= !empty($f['wide_title']) ? '' : ' max-w-[16ch]' ?>"><?= enw_rich($f['heading']) ?></h1>
    <?php if ($f['text'] !== ''): ?><p class="max-w-[56ch] text-[1.1rem] text-ink-dim"><?= enw_rich($f['text']) ?></p><?php endif; ?>
  </div>
</section>
