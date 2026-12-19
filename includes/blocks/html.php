<?php
// Built-in "HTML" block. The HTML is cleaned by enw_html_block() (includes/html-core.php): scripts, iframes,
// forms and event handlers are removed unless an admin switched the HTML block to "trusted" mode.
// Every class is written out in full so Tailwind compiles it.
$width = ['narrow' => 'mx-auto max-w-[720px]', 'normal' => 'mx-auto max-w-none', 'full' => 'max-w-none'];
$widthCls = $width[$f['width'] ?? 'normal'] ?? $width['normal'];
?>
<section class="band <?php echo enw_band($f['bg'] ?? 'bg'); ?>"<?php echo enw_block_attrs($b); ?>>
  <div class="<?php echo ($f['width'] ?? '') === 'full' ? 'w-full' : 'wrap'; ?> reveal">
    <div class="enw-html <?php echo $widthCls; ?>"><?php echo enw_html_block($f['html'] ?? ''); ?></div>
  </div>
</section>
