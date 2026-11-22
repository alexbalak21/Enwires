<?php
// Preset "Photo + text". Every class is written out in full (see preset-section.php).
$img = $f['image'] ?? ['src' => '', 'alt' => ''];
$imageFirst = ($f['image_side'] ?? 'right') === 'left';
$link = $f['button_link'] ?? 'contact.php';
$photo = $img['src'] !== ''
    ? '<div><img class="h-auto w-full" src="' . enw_img_src($img['src']) . '" alt="' . enw_attr($img['alt']) . '"></div>'
    : '';
?>
<section class="band <?php echo enw_band($f['bg'] ?? 'bg'); ?>"<?php echo enw_block_attrs($b); ?>>
  <div class="wrap split items-center reveal">
    <?php if ($imageFirst) { echo $photo; } ?>
    <div>
      <?php if (($f['heading'] ?? '') !== ''): ?>
        <h2 class="text-[length:clamp(1.6rem,3vw,2.2rem)]"><?php echo enw_rich($f['heading']); ?></h2>
      <?php endif; ?>
      <?php foreach (enw_paras($f['text'] ?? '') as $para): ?>
        <p><?php echo $para; ?></p>
      <?php endforeach; ?>
      <?php if (($f['button'] ?? '') !== ''): ?>
        <div class="mt-6"><a class="btn btn-primary" href="<?php echo enw_attr(enw_link_href($link)); ?>"><?php echo enw_rich($f['button']); ?></a></div>
      <?php endif; ?>
    </div>
    <?php if (!$imageFirst) { echo $photo; } ?>
  </div>
</section>
