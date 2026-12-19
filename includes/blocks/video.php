<?php
// Built-in "Video" block. Every class is written out in full so Tailwind compiles it.
$ratio = [
    'wide'    => 'aspect-video',
    'cinema'  => 'aspect-[21/9]',
    'classic' => 'aspect-[4/3]',
    'square'  => 'aspect-square',
];
$width = ['full' => 'max-w-none', 'narrow' => 'max-w-[760px]'];
$ratioCls = $ratio[$f['ratio'] ?? 'wide'] ?? $ratio['wide'];
$widthCls = $width[$f['width'] ?? 'full'] ?? $width['full'];
$media = enw_video_html($f['video'] ?? [], $f['poster'] ?? [], $f['mode'] ?? 'player', 'absolute inset-0 h-full w-full object-cover');
if ($media === '' || strpos($media, 'No video selected') !== false) {   // no file: a YouTube / Vimeo address, if given
    $embed = enw_video_embed_html($f['embed'] ?? '', $f['poster'] ?? [], $f['video']['label'] ?? '');
    if ($embed !== '') $media = $embed;
}
?>
<section class="band <?php echo enw_band($f['bg'] ?? 'charcoal'); ?>"<?php echo enw_block_attrs($b); ?>>
  <div class="wrap reveal">
    <?php if (($f['heading'] ?? '') !== '' || ($f['text'] ?? '') !== ''): ?>
    <div class="section-head <?php echo $widthCls; ?> mx-auto">
      <?php if (($f['heading'] ?? '') !== ''): ?><h2><?php echo enw_rich($f['heading']); ?></h2><?php endif; ?>
      <?php foreach (enw_paras($f['text'] ?? '') as $para): ?><p><?php echo $para; ?></p><?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php if ($media !== ''): ?>
    <div class="<?php echo $widthCls; ?> mx-auto">
      <div class="relative overflow-hidden bg-black <?php echo $ratioCls; ?>"><?php echo $media; ?></div>
    </div>
    <?php endif; ?>
  </div>
</section>
