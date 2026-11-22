<?php
// Preset "Text section" (used by custom block types). Every class is written out in full
// so Tailwind compiles it: do not build class names with string concatenation.
$align = ($f['align'] ?? 'left') === 'center'
    ? 'mx-auto text-center [&_p]:mx-auto'
    : '';
$width = ($f['width'] ?? 'normal') === 'narrow' ? 'max-w-[640px]' : 'max-w-none';
$btnRow = ($f['align'] ?? 'left') === 'center' ? 'flex justify-center' : '';
$link = $f['button_link'] ?? 'contact.php';
?>
<section class="band <?php echo enw_band($f['bg'] ?? 'bg'); ?>"<?php echo enw_block_attrs($b); ?>>
  <div class="wrap reveal">
    <div class="<?php echo $width; ?> <?php echo $align; ?>">
      <?php if (($f['heading'] ?? '') !== ''): ?>
        <h2 class="text-[length:clamp(1.6rem,3vw,2.2rem)]"><?php echo enw_rich($f['heading']); ?></h2>
      <?php endif; ?>
      <?php foreach (enw_paras($f['text'] ?? '') as $para): ?>
        <p><?php echo $para; ?></p>
      <?php endforeach; ?>
      <?php if (($f['button'] ?? '') !== ''): ?>
        <div class="mt-6 <?php echo $btnRow; ?>">
          <a class="btn btn-primary" href="<?php echo enw_attr(enw_link_href($link)); ?>"><?php echo enw_rich($f['button']); ?></a>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>
