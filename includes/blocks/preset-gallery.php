<?php
// Preset "Photo grid". Every class is written out in full (see preset-section.php).
$cols = [
    '2' => 'grid-cols-[repeat(2,1fr)] max-[620px]:grid-cols-[1fr]',
    '3' => 'grid-cols-[repeat(3,1fr)] max-[820px]:grid-cols-[repeat(2,1fr)] max-[620px]:grid-cols-[1fr]',
    '4' => 'grid-cols-[repeat(4,1fr)] max-[960px]:grid-cols-[repeat(2,1fr)] max-[620px]:grid-cols-[1fr]',
];
$colsCls = $cols[$f['columns'] ?? '3'] ?? $cols['3'];
?>
<section class="band <?php echo enw_band($f['bg'] ?? 'bg'); ?>"<?php echo enw_block_attrs($b); ?>>
  <div class="wrap reveal">
    <?php if (($f['heading'] ?? '') !== '' || ($f['text'] ?? '') !== ''): ?>
    <div class="section-head">
      <?php if (($f['heading'] ?? '') !== ''): ?><h2><?php echo enw_rich($f['heading']); ?></h2><?php endif; ?>
      <?php foreach (enw_paras($f['text'] ?? '') as $para): ?><p><?php echo $para; ?></p><?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="grid gap-3.5 <?php echo $colsCls; ?>">
      <?php foreach (($f['images'] ?? []) as $img): if ($img['src'] === '') continue; ?>
        <img class="aspect-[4/3] h-auto w-full object-cover" src="<?php echo enw_img_src($img['src']); ?>" alt="<?php echo enw_attr($img['alt']); ?>" loading="lazy">
      <?php endforeach; ?>
    </div>
  </div>
</section>
