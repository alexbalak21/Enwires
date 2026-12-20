<section class="hero"<?= enw_block_attrs($b) ?>>
  <div class="wrap animate-fade-up pb-16">
    <?php if ($f['eyebrow'] !== ''): ?><p class="mb-3.5 max-w-[46ch] font-display text-[1.15rem] text-ink-dim"><?= enw_rich($f['eyebrow']) ?></p><?php endif; ?>
    <h1 class="max-w-[14ch] text-[length:clamp(2.2rem,5.2vw,4rem)] text-ink"><?= enw_rich($f['headline']) ?></h1>
    <?php if ($f['text'] !== ''): ?><p class="max-w-[46ch] text-[1.15rem] text-ink-dim"><?= enw_rich($f['text']) ?></p><?php endif; ?>
    <?php if ($f['cta_primary'] !== '' || $f['cta_secondary'] !== ''): ?>
    <div class="mt-7 flex flex-wrap gap-4">
      <?php if ($f['cta_primary'] !== ''): ?><a href="<?= enw_href($f['cta_primary_link']) ?>" class="btn btn-primary"><?= enw_rich($f['cta_primary']) ?></a><?php endif; ?>
      <?php if ($f['cta_secondary'] !== ''): ?><a href="<?= enw_href($f['cta_secondary_link']) ?>" class="btn btn-ghost"><?= enw_rich($f['cta_secondary']) ?></a><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</section>
