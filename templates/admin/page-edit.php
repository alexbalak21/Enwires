<?php
use Enwires\Content\Resolver;
$key = $page['key'];
$base = "/admin/pages/$key";
$n = fn(string $id, string $path) => 'blocks[' . $id . ']' . $path;           // field name helper
$txt = function (array $b, array $p) use ($lang): string { $v = $b['i18n'][$lang] ?? []; foreach ($p as $x) { $v = is_array($v) ? ($v[$x] ?? null) : null; } return is_string($v) ? $v : ''; };
$enPh = function (array $b, array $p) use ($lang): string { return $lang === 'en' ? '' : Resolver::text($b, 'en', $p); };
$input = function (string $name, string $val, string $label, string $placeholder = '', string $type = 'text') {
    echo '<label>', enw_e($label), $type === 'textarea'
        ? '<textarea name="' . enw_e($name) . '" rows="3" placeholder="' . enw_e($placeholder) . '">' . enw_e($val) . '</textarea>'
        : '<input name="' . enw_e($name) . '" value="' . enw_e($val) . '" placeholder="' . enw_e($placeholder) . '">', '</label>';
};
$imagePicker = function (string $name, string $val) use ($images) {
    $id = 'img_' . md5($name);
    echo '<input name="', enw_e($name), '" value="', enw_e($val), '" list="', $id, '" placeholder="photo.jpg">';
    echo '<datalist id="', $id, '">'; foreach ($images as $f) echo '<option value="', enw_e($f), '">'; echo '</datalist>';
    if ($val !== '') echo '<img class="thumb" src="/assets/img/', enw_e($val), '" alt="">';
};
?>
<div class="bar">
  <h1><?= enw_e($page['label']) ?> <small><?= enw_e($page['status']) ?><?= $dirty ? ' · unpublished changes' : '' ?></small></h1>
  <p><a href="<?= $base ?>/settings">Settings</a> · <a href="<?= $base ?>/history">History</a></p>
</div>
<nav class="tabs" aria-label="Language"><?php foreach ($languages as $c => $l): ?><a href="<?= $base ?>?lang=<?= enw_e($c) ?>" <?= $c === $lang ? 'aria-current="page"' : '' ?>><?= enw_e($l['name']) ?></a><?php endforeach; ?></nav>
<?php if ($lang !== 'en'): ?><p class="hint">You are editing <strong><?= enw_e($languages[$lang]['name']) ?></strong>. Empty fields show the English text on the site (grey hint in the field). Photos, links and layout are shared by all languages.</p><?php endif; ?>

<div class="editor">
<form method="post" action="<?= $base ?>" class="blocks">
  <input type="hidden" name="_csrf" value="<?= enw_e($csrf) ?>"><input type="hidden" name="lang" value="<?= enw_e($lang) ?>"><input type="hidden" name="revision" value="<?= (int) $page['revision'] ?>">
  <div class="actions sticky"><button class="primary" name="action" value="save">Save draft</button>
    <input name="note" placeholder="What changed? (optional)" aria-label="Publish note"><button name="action" value="publish">Save and publish</button></div>

  <fieldset class="seo"><legend>Search engines — <?= enw_e($languages[$lang]['name']) ?></legend>
    <?php $mt = $doc['meta'][$lang] ?? []; ?>
    <?php $input('meta[title]', (string) ($mt['title'] ?? ''), 'Page title (max 200)', $lang === 'en' ? '' : (string) ($doc['meta']['en']['title'] ?? '')); ?>
    <?php $input('meta[description]', (string) ($mt['description'] ?? ''), 'Description (about 150 characters)', $lang === 'en' ? '' : (string) ($doc['meta']['en']['description'] ?? ''), 'textarea'); ?>
    <?php $input('meta[keywords]', (string) ($mt['keywords'] ?? ''), 'Keywords', $lang === 'en' ? '' : (string) ($doc['meta']['en']['keywords'] ?? '')); ?>
  </fieldset>

  <?php foreach ($doc['blocks'] as $i => $b): $id = $b['id']; $type = $types[$b['type']] ?? null; if (!$type) continue; ?>
  <section class="block" id="b-<?= enw_e($id) ?>">
    <input type="hidden" name="order[]" value="<?= enw_e($id) ?>">
    <header><h2><?= enw_e($type['label']) ?></h2>
      <span class="tools"><button name="action" value="up:<?= enw_e($id) ?>" <?= $i === 0 ? 'disabled' : '' ?> aria-label="Move up">↑</button>
      <button name="action" value="down:<?= enw_e($id) ?>" <?= $i === count($doc['blocks']) - 1 ? 'disabled' : '' ?> aria-label="Move down">↓</button>
      <button name="action" value="dup:<?= enw_e($id) ?>">Duplicate</button>
      <button class="danger" name="action" value="del:<?= enw_e($id) ?>" data-confirm="Delete this block?">Delete</button></span></header>
    <?php foreach ($type['fields'] as $f): $fn = $f['name']; $props = $b['props'] ?? [];
      switch ($f['type']):
        case 'text': case 'textarea':
          $input($n($id, "[i18n][$lang][$fn]"), $txt($b, [$fn]), $f['label'], $enPh($b, [$fn]), $f['type']); break;
        case 'select': $cur = (string) ($props[$fn] ?? $f['default'] ?? ''); ?>
          <label><?= enw_e($f['label']) ?><select name="<?= enw_e($n($id, "[props][$fn]")) ?>"><?php foreach ($f['options'] as $v => $lab): ?><option value="<?= enw_e($v) ?>" <?= $v === $cur ? 'selected' : '' ?>><?= enw_e($lab) ?></option><?php endforeach; ?></select></label>
        <?php break;
        case 'checkbox': $cur = (bool) ($props[$fn] ?? $f['default'] ?? false); ?>
          <label class="check"><input type="hidden" name="<?= enw_e($n($id, "[props][$fn]")) ?>" value="0"><input type="checkbox" name="<?= enw_e($n($id, "[props][$fn]")) ?>" value="1" <?= $cur ? 'checked' : '' ?>> <?= enw_e($f['label']) ?></label>
        <?php break;
        case 'link': $cur = (string) ($props[$fn] ?? $f['default'] ?? ''); ?>
          <label><?= enw_e($f['label']) ?><select name="<?= enw_e($n($id, "[props][$fn]")) ?>">
            <?php foreach ($pagesAll as $pk => $pp): if (!$pp['has_url'] || $pp['status'] === 'archived') continue; ?><option value="page:<?= enw_e($pk) ?>" <?= $cur === "page:$pk" ? 'selected' : '' ?>><?= enw_e($pp['label']) ?></option><?php endforeach; ?>
            <?php if ($cur !== '' && !str_starts_with($cur, 'page:')): ?><option value="<?= enw_e($cur) ?>" selected><?= enw_e($cur) ?></option><?php endif; ?></select></label>
        <?php break;
        case 'image': ?>
          <div class="field"><span class="lbl"><?= enw_e($f['label']) ?> (shared)</span><?php $imagePicker($n($id, "[props][$fn][src]"), (string) ($props[$fn]['src'] ?? '')); ?></div>
          <?php $input($n($id, "[i18n][$lang][$fn][alt]"), $txt($b, [$fn, 'alt']), 'Photo description (alt text)', $enPh($b, [$fn, 'alt']));
                $input($n($id, "[i18n][$lang][$fn][caption]"), $txt($b, [$fn, 'caption']), 'Caption', $enPh($b, [$fn, 'caption'])); break;
        case 'gallery': ?>
          <div class="rows"><span class="lbl"><?= enw_e($f['label']) ?></span>
          <?php foreach ((array) ($props[$fn] ?? []) as $ri => $row): $rid = (string) ($row['id'] ?? ''); ?>
            <div class="row-item"><input type="hidden" name="<?= enw_e($n($id, "[props][$fn][$ri][id]")) ?>" value="<?= enw_e($rid) ?>">
              <div class="field"><?php $imagePicker($n($id, "[props][$fn][$ri][src]"), (string) ($row['src'] ?? '')); ?></div>
              <?php $input($n($id, "[i18n][$lang][$fn][$rid][alt]"), $txt($b, [$fn, $rid, 'alt']), 'Description (alt text)', $enPh($b, [$fn, $rid, 'alt'])); ?>
              <button class="link danger" name="action" value="row-del:<?= enw_e($id) ?>:<?= enw_e($fn) ?>:<?= enw_e($rid) ?>">Remove</button></div>
          <?php endforeach; ?>
          <button name="action" value="row-add:<?= enw_e($id) ?>:<?= enw_e($fn) ?>">Add a photo</button></div>
        <?php break;
        case 'repeater': ?>
          <div class="rows"><span class="lbl"><?= enw_e($f['label']) ?></span>
          <?php foreach ((array) ($props[$fn] ?? []) as $ri => $row): $rid = (string) ($row['id'] ?? ''); ?>
            <div class="row-item"><input type="hidden" name="<?= enw_e($n($id, "[props][$fn][$ri][id]")) ?>" value="<?= enw_e($rid) ?>">
              <?php foreach ($f['sub'] as $s) $input($n($id, "[i18n][$lang][$fn][$rid][{$s['name']}]"), $txt($b, [$fn, $rid, $s['name']]), $s['label'], $enPh($b, [$fn, $rid, $s['name']]), $s['type']); ?>
              <button class="link danger" name="action" value="row-del:<?= enw_e($id) ?>:<?= enw_e($fn) ?>:<?= enw_e($rid) ?>">Remove</button></div>
          <?php endforeach; ?>
          <button name="action" value="row-add:<?= enw_e($id) ?>:<?= enw_e($fn) ?>">Add an item</button></div>
        <?php break;
      endswitch; endforeach; ?>
    <div class="addafter"><select name="new_type" aria-label="Block type to add below"><?php foreach ($types as $t => $d): ?><option value="<?= enw_e($t) ?>"><?= enw_e($d['label']) ?></option><?php endforeach; ?></select>
      <button name="action" value="add-after:<?= enw_e($id) ?>">Add a block below</button></div>
  </section>
  <?php endforeach; ?>
  <?php if (!$doc['blocks']): ?>
  <div class="addbox"><p>This page has no blocks yet.</p><select name="new_type" aria-label="Block type"><?php foreach ($types as $t => $d): ?><option value="<?= enw_e($t) ?>"><?= enw_e($d['label']) ?></option><?php endforeach; ?></select> <button name="action" value="add">Add the first block</button></div>
  <?php endif; ?>
</form>
<aside class="preview"><p class="hint">Preview of the saved draft (<?= enw_e($languages[$lang]['name']) ?>). Save to refresh. <a href="/admin/preview/<?= enw_e($key) ?>/<?= enw_e($lang) ?>" target="_blank" rel="noopener">Open full size</a></p>
<iframe title="Preview" src="/admin/preview/<?= enw_e($key) ?>/<?= enw_e($lang) ?>"></iframe></aside>
</div>
