<section class="band band-charcoal pt-16<?php echo !empty($f['tight']) ? ' pb-14' : ''; ?>"<?php echo enw_block_attrs($b); ?>>
  <div class="wrap">
    <?php if ($f['eyebrow'] !== ''): ?><p class="mb-3.5 font-display text-[.95rem] text-red"><?php echo enw_rich($f['eyebrow']); ?></p><?php endif; ?>
    <h1 class="text-[length:clamp(2rem,4.5vw,3.2rem)]<?php echo !empty($f['wide_title']) ? '' : ' max-w-[16ch]'; ?>"><?php echo enw_rich($f['heading']); ?></h1>
    <?php if ($f['text'] !== ''): ?>
    <p class="max-w-[56ch] text-[1.1rem] text-ink-dim">
      <?php echo enw_rich($f['text']); ?>
    </p>
    <?php endif; ?>
  </div>
</section>
