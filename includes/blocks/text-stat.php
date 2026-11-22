<?php $statLeft = ($f['layout'] === 'stat-left'); ?>
<section class="band <?php echo enw_band($f['bg']); ?>"<?php echo enw_block_attrs($b); ?>>
  <div class="wrap split reveal">
    <?php if ($statLeft): ?>
    <div class="border-l-[3px] border-red pl-[22px]">
      <div class="font-display text-[length:clamp(3rem,7vw,5.2rem)] font-bold leading-none text-ink [.band-paper_&]:text-red"><?php echo enw_rich($f['stat_number']); ?></div>
      <div class="mt-2.5 text-[.95rem] text-ink-dim [.band-paper_&]:text-ink-on-paper-dim"><?php echo enw_rich($f['stat_label']); ?></div>
    </div>
    <div>
      <h2 class="text-[1.5rem]"><?php echo enw_rich($f['heading']); ?></h2>
      <?php if ($f['p1'] !== ''): ?><p><?php echo enw_rich($f['p1']); ?></p><?php endif; ?>
      <?php if ($f['p2'] !== ''): ?><p><?php echo enw_rich($f['p2']); ?></p><?php endif; ?>
    </div>
    <?php else: ?>
    <div>
      <div class="section-head">
        <h2><?php echo enw_rich($f['heading']); ?></h2>
      </div>
      <?php if ($f['p1'] !== ''): ?><p><?php echo enw_rich($f['p1']); ?></p><?php endif; ?>
      <?php if ($f['p2'] !== ''): ?><p><?php echo enw_rich($f['p2']); ?></p><?php endif; ?>
    </div>
    <div class="border-l-[3px] border-red pl-[22px]">
      <div class="font-display text-[length:clamp(3rem,7vw,5.2rem)] font-bold leading-none text-ink [.band-paper_&]:text-red"><?php echo enw_rich($f['stat_number']); ?></div>
      <div class="mt-2.5 text-[.95rem] text-ink-dim [.band-paper_&]:text-ink-on-paper-dim"><?php echo enw_rich($f['stat_label']); ?></div>
    </div>
    <?php endif; ?>
  </div>
</section>
