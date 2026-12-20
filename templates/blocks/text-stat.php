<?php $statLeft = ($f['layout'] === 'stat-left');
$stat = function () use ($f): string { return '<div class="border-l-[3px] border-red pl-[22px]"><div class="font-display text-[length:clamp(3rem,7vw,5.2rem)] font-bold leading-none text-ink [.band-paper_&]:text-red">' . enw_rich($f['stat_number']) . '</div><div class="mt-2.5 text-[.95rem] text-ink-dim [.band-paper_&]:text-ink-on-paper-dim">' . enw_rich($f['stat_label']) . '</div></div>'; };
?>
<section class="band <?= enw_band($f['bg']) ?>"<?= enw_block_attrs($b) ?>>
  <div class="wrap split reveal">
    <?php if ($statLeft): ?>
    <?= $stat() ?>
    <div>
      <h2 class="text-[1.5rem]"><?= enw_rich($f['heading']) ?></h2>
      <?php if ($f['p1'] !== ''): ?><p><?= enw_rich($f['p1']) ?></p><?php endif; ?>
      <?php if ($f['p2'] !== ''): ?><p><?= enw_rich($f['p2']) ?></p><?php endif; ?>
    </div>
    <?php else: ?>
    <div>
      <div class="section-head"><h2><?= enw_rich($f['heading']) ?></h2></div>
      <?php if ($f['p1'] !== ''): ?><p><?= enw_rich($f['p1']) ?></p><?php endif; ?>
      <?php if ($f['p2'] !== ''): ?><p><?= enw_rich($f['p2']) ?></p><?php endif; ?>
    </div>
    <?= $stat() ?>
    <?php endif; ?>
  </div>
</section>
