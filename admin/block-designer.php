<?php
// Block designer: build a block as a tree of elements (containers, headings, texts, buttons,
// images, repeated lists and slots for other blocks) and style each element with classes.
// See includes/block-design.php for the model. Saved blocks appear in the library and the page builder.
require_once __DIR__ . '/includes/auth.php';
admin_require_login();
require_once __DIR__ . '/includes/block-types-store.php';

function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

$starters = bt_design_starters();
$custom = enw_block_types_custom();
$key = isset($_GET['key']) ? (string) $_GET['key'] : '';
$editing = ($key !== '' && isset($custom[$key]) && $custom[$key]['preset'] === 'design') ? $custom[$key] : null;
$from = isset($_GET['from']) ? (string) $_GET['from'] : '';

$pageTitle = 'Block designer';
$mainClass = 'admin-main-wide';

// Step 1 of a new block: pick a starting point.
if (!$editing && !isset($starters[$from])) {
    require __DIR__ . '/includes/layout-header.php';
    ?>
    <a href="blocks.php" class="back-link">&larr; Back to the block library</a>
    <h1>Design a block</h1>
    <p class="subtitle">Pick a starting point. You can change everything afterwards: the elements, their classes, and where other blocks go.</p>
    <div class="lib-grid">
    <?php foreach ($starters as $sid => $st): ?>
      <a class="lib-card" style="text-decoration:none;color:inherit;" href="block-designer.php?from=<?php echo h($sid); ?>">
        <h3><?php echo h($st['name']); ?></h3>
        <p><?php echo h($st['description']); ?></p>
        <?php if ($st['builtin']): ?><p class="field-hint">Imitates the built-in “<?php echo h($st['builtin']); ?>” block (a copy you can edit).</p><?php endif; ?>
      </a>
    <?php endforeach; ?>
    </div>
    <?php
    require __DIR__ . '/includes/layout-footer.php';
    exit;
}

$tree = $editing ? $editing['design'] : $starters[$from]['tree'];
$names = [];
$count = 0;
$tree = enw_design_clean($tree, $names, $count);      // gives starters their ids / field names
$boot = [
    'key'         => $editing ? $key : '',
    'label'       => $editing ? $editing['label'] : preg_replace('/\s*\(copy\)$/', '', $starters[$from]['name']),
    'description' => $editing ? $editing['description'] : $starters[$from]['description'],
    'tree'        => $tree,
    'compiled'    => array_keys(bt_compiled_classes()),
    'tags'        => array_combine(enw_design_kinds(), array_map('enw_design_tags', enw_design_kinds())),
    'csrf'        => admin_csrf_token(),
];
$bootJson = json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
require __DIR__ . '/includes/layout-header.php';
?>
<div class="bl-head">
  <div style="min-width:0;flex:1;">
    <a href="blocks.php" class="back-link">&larr; Block library</a>
    <div class="dz-namebar">
      <input type="text" id="dz-label" maxlength="60" placeholder="Block name" aria-label="Block name">
      <input type="text" id="dz-desc" maxlength="200" placeholder="Short description (shown in the library)" aria-label="Description">
    </div>
  </div>
  <div class="bl-head-actions">
    <span id="dz-status" class="field-hint" role="status"></span>
    <button type="button" class="btn-primary" id="dz-save">Save block</button>
  </div>
</div>

<div class="dz-app">
  <aside class="dz-tree-wrap">
    <div class="dz-panel-title">Structure</div>
    <div id="dz-tree" role="tree" aria-label="Elements"></div>
    <div class="dz-add" id="dz-add" aria-label="Add an element"></div>
  </aside>

  <section class="dz-stage-wrap">
    <div class="bl-toolbar">
      <div class="bl-title">Live preview</div>
      <div class="bl-seg" id="dz-len"><button type="button" data-len="short" aria-pressed="true">Short text</button><button type="button" data-len="long" aria-pressed="false">Long text</button></div>
      <div class="bl-seg" id="dz-dev"><button type="button" data-w="1280" aria-pressed="true">Desktop</button><button type="button" data-w="768" aria-pressed="false">Tablet</button><button type="button" data-w="375" aria-pressed="false">Mobile</button></div>
    </div>
    <div class="bl-stage" id="dz-stage">
      <div class="bl-frame-box" id="dz-box"><iframe id="dz-frame" name="dz-frame" title="Preview" tabindex="-1"></iframe></div>
    </div>
    <div class="dz-pending" id="dz-pending"></div>
  </section>

  <aside class="dz-inspector" id="dz-inspector" aria-label="Element settings"></aside>
</div>

<form id="dz-pv-form" method="post" action="block-preview.php" target="dz-frame" style="display:none">
  <input type="hidden" name="design" id="dz-pv-design"><input type="hidden" name="len" id="dz-pv-len" value="short">
</form>

<script type="application/json" id="dz-boot"><?php echo $bootJson; ?></script>
<script src="assets/designer.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/designer.js'); ?>"></script>
<?php require __DIR__ . '/includes/layout-footer.php'; ?>
