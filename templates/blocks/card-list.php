<section class="band <?= enw_band($f['bg']) ?>"<?= enw_block_attrs($b) ?>>
  <div class="wrap reveal">
    <div class="section-head"><h2><?= enw_rich($f['heading']) ?></h2></div>
    <ul class="m-0 max-w-[68ch] list-none p-0">
      <?php foreach ($f['items'] as $item): ?>
      <li class="grid grid-cols-[160px_1fr] gap-6 border-t border-line py-[26px] last:border-b max-[620px]:grid-cols-[1fr] max-[620px]:gap-2">
        <h3 class="m-0 text-[1.05rem] text-ink"><?= enw_rich($item['title']) ?></h3>
        <p class="m-0 text-ink-dim"><?= enw_rich($item['text']) ?></p>
      </li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>
