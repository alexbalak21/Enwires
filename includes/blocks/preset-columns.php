<?php
// Preset "Columns of cards". Every class is written out in full (see preset-section.php).
$cols = [
    '2' => 'grid-cols-[repeat(2,1fr)] max-[820px]:grid-cols-[1fr]',
    '3' => 'grid-cols-[repeat(3,1fr)] max-[820px]:grid-cols-[1fr]',
    '4' => 'grid-cols-[repeat(4,1fr)] max-[960px]:grid-cols-[repeat(2,1fr)] max-[620px]:grid-cols-[1fr]',
];
$card = [
    'plain'    => 'border-t border-line pt-5 [.band-paper_&]:border-line-on-paper',
    'bordered' => 'border border-line p-6 [.band-paper_&]:border-line-on-paper',
];
$colsCls = $cols[$f['columns'] ?? '3'] ?? $cols['3'];
$cardCls = $card[$f['card_style'] ?? 'bordered'] ?? $card['bordered'];
?>
<section class="band <?php echo enw_band($f['bg'] ?? 'bg'); ?>"<?php echo enw_block_attrs($b); ?>>
  <div class="wrap reveal">
    <?php if (($f['heading'] ?? '') !== '' || ($f['text'] ?? '') !== ''): ?>
    <div class="section-head">
      <?php if (($f['heading'] ?? '') !== ''): ?><h2><?php echo enw_rich($f['heading']); ?></h2><?php endif; ?>
      <?php foreach (enw_paras($f['text'] ?? '') as $para): ?><p><?php echo $para; ?></p><?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="grid gap-6 <?php echo $colsCls; ?>">
      <?php foreach (($f['items'] ?? []) as $item): ?>
        <div class="<?php echo $cardCls; ?>">
          <h3 class="mb-2 text-[1.1rem]"><?php echo enw_rich($item['title']); ?></h3>
          <p class="m-0"><?php echo enw_rich($item['text']); ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
