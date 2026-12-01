<?php
// Block builder: create or edit a custom block type from a preset layout.
require_once __DIR__ . '/includes/auth.php';
admin_require_login();
require_once __DIR__ . '/includes/block-types-store.php';

function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

$presets = enw_block_presets();
$custom = enw_block_types_custom();
$key = isset($_GET['key']) ? (string) $_GET['key'] : '';
$editing = ($key !== '' && isset($custom[$key])) ? $custom[$key] : null;
if ($editing && $editing['preset'] === 'design') {   // designed blocks are edited in the designer
    header('Location: block-designer.php?key=' . urlencode($key));
    exit;
}
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf()) {
        $error = 'Your session expired — please try again.';
    } else {
        $r = $editing ? bt_update($key, $_POST) : bt_create($_POST);
        if ($r['ok']) {
            $_SESSION['bt_flash'] = ['success', $editing ? 'Block saved.' : 'Block created. You can now add it to any page from the builder.'];
            header('Location: blocks.php');
            exit;
        }
        $error = $r['error'];
    }
}

// Values shown in the form: what was posted, else the stored type, else defaults.
$val = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : ($editing ?? []);
$selPreset = $editing['preset'] ?? (string) ($val['preset'] ?? array_key_first($presets));
if (!isset($presets[$selPreset])) $selPreset = array_key_first($presets);

$pageTitle = $editing ? 'Edit block' : 'Create a block';
require __DIR__ . '/includes/layout-header.php';
?>

<a href="blocks.php" class="back-link">&larr; Back to the block library</a>
<h1><?php echo $editing ? 'Edit “' . h($editing['label']) . '”' : 'Create a block'; ?></h1>
<p class="subtitle">Pick a layout, name your block and choose what editors can fill in. The look is fixed by the layout, so it always matches the site.</p>

<?php if ($error): ?><div class="alert alert-error"><?php echo h($error); ?></div><?php endif; ?>

<form method="post" class="panel">
  <?php echo admin_csrf_field(); ?>

  <div class="field">
    <label class="field-label" for="label">Name</label>
    <input type="text" id="label" name="label" maxlength="60" required value="<?php echo h($val['label'] ?? ''); ?>" placeholder="Our values">
  </div>
  <div class="field">
    <label class="field-label" for="description">Short description (shown in the library)</label>
    <input type="text" id="description" name="description" maxlength="200" value="<?php echo h($val['description'] ?? ''); ?>">
  </div>

  <div class="field">
    <span class="field-label">Layout</span>
    <?php if ($editing): ?>
      <p><strong><?php echo h($presets[$selPreset]['label']); ?></strong> <span class="field-hint">— <?php echo h($presets[$selPreset]['description']); ?> (the layout cannot be changed once created)</span></p>
    <?php else: foreach ($presets as $pid => $pr): ?>
      <label class="pg-inline"><input type="radio" name="preset" value="<?php echo h($pid); ?>" <?php echo $pid === $selPreset ? 'checked' : ''; ?>>
        <strong><?php echo h($pr['label']); ?></strong> <span class="field-hint">— <?php echo h($pr['description']); ?></span></label>
    <?php endforeach; endif; ?>
  </div>

  <?php foreach ($presets as $pid => $pr): if ($editing && $pid !== $selPreset) continue;
        $partsOn = $editing ? $editing['parts'] : (($val['preset'] ?? '') === $pid ? ($val['parts'] ?? []) : array_keys($pr['parts'])); ?>
  <fieldset class="bt-set" data-preset="<?php echo h($pid); ?>" style="border:0;padding:0;margin:0;">
    <?php if ($pr['parts']): ?>
    <div class="field">
      <span class="field-label">Optional parts</span>
      <?php foreach ($pr['parts'] as $partId => $part): ?>
        <label class="pg-inline"><input type="checkbox" name="parts[]" value="<?php echo h($partId); ?>" <?php echo in_array($partId, $partsOn, true) ? 'checked' : ''; ?>> <?php echo h($part['label']); ?></label>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="field">
      <span class="field-label">Field names editors will see</span>
      <?php foreach ($pr['fields'] as $fd): $lab = $editing ? ($editing['labels'][$fd['name']] ?? '') : (($val['preset'] ?? '') === $pid ? ($val['labels'][$fd['name']] ?? '') : ''); ?>
        <div class="pg-slug-row">
          <label style="width:160px;"><?php echo h($fd['label']); ?></label>
          <input type="text" name="labels[<?php echo h($fd['name']); ?>]" value="<?php echo h($lab); ?>" placeholder="<?php echo h($fd['label']); ?>" maxlength="80">
        </div>
      <?php endforeach; ?>
      <p class="field-hint">Leave empty to keep the default name.</p>
    </div>

    <div class="field">
      <span class="field-label">Layout defaults (editors can still change them on each block)</span>
      <?php foreach ($pr['options'] as $opt):
            $cur = $editing ? ($editing['options'][$opt['name']] ?? $opt['default']) : ((($val['preset'] ?? '') === $pid) ? ($val['options'][$opt['name']] ?? $opt['default']) : $opt['default']); ?>
        <div class="pg-slug-row">
          <label style="width:160px;"><?php echo h($opt['label']); ?></label>
          <select name="options[<?php echo h($opt['name']); ?>]">
            <?php foreach ($opt['options'] as $ov => $ol): ?>
              <option value="<?php echo h($ov); ?>" <?php echo (string) $ov === (string) $cur ? 'selected' : ''; ?>><?php echo h($ol); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endforeach; ?>
    </div>
  </fieldset>
  <?php endforeach; ?>

  <div class="form-actions">
    <button type="submit" class="btn-primary"><?php echo $editing ? 'Save block' : 'Create block'; ?></button>
    <a class="btn-secondary" href="blocks.php">Cancel</a>
  </div>
</form>

<script>
// Only the chosen layout's options are sent.
(function () {
  var sets = document.querySelectorAll('.bt-set');
  function sync() {
    var checked = document.querySelector('input[name=preset]:checked');
    sets.forEach(function (s) {
      var on = !checked || s.getAttribute('data-preset') === checked.value;
      s.style.display = on ? '' : 'none';
      s.disabled = !on;
    });
  }
  document.querySelectorAll('input[name=preset]').forEach(function (r) { r.addEventListener('change', sync); });
  sync();
})();
</script>

<?php require __DIR__ . '/includes/layout-footer.php'; ?>
