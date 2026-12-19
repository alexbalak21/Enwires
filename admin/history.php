<?php
// Page history: every saved version of a page, what changed, a preview, and "Restore".
require_once __DIR__ . '/includes/auth.php';
admin_require_login();
require_once __DIR__ . '/includes/history-store.php';

function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

$pages = enw_block_pages();
$page = (string) ($_GET['page'] ?? ($_POST['page'] ?? ''));
if (!isset($pages[$page])) {
    http_response_code(404);
    $pageTitle = 'History';
    require __DIR__ . '/includes/layout-header.php';
    echo '<h1>History</h1><p>Choose a page from <a href="pages.php">Pages</a>.</p>';
    require __DIR__ . '/includes/layout-footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf()) {
        $_SESSION['hs_flash'] = ['error', 'Your session expired — please try again.'];
    } elseif (($_POST['action'] ?? '') === 'restore') {
        $r = hs_restore($page, (string) ($_POST['v'] ?? ''));
        $_SESSION['hs_flash'] = $r['ok'] ? ['success', 'Version restored. The version it replaced is in the list below, so you can go back.'] : ['error', $r['error']];
    }
    header('Location: history.php?page=' . urlencode($page));
    exit;
}
$flash = $_SESSION['hs_flash'] ?? null;
unset($_SESSION['hs_flash']);

$versions = hs_list($page);
$sel = (string) ($_GET['v'] ?? ($versions[0]['id'] ?? ''));
$languages = enw_admin_languages();
$lang = isset($_GET['lang']) && isset($languages[$_GET['lang']]) ? $_GET['lang'] : 'en';
$settings = hs_settings();
$pageTitle = 'History: ' . $pages[$page];
$mainClass = 'admin-main-wide';
require __DIR__ . '/includes/layout-header.php';
?>
<div class="bl-head">
  <div>
    <a href="pages.php" class="back-link">&larr; Pages</a>
    <h1>History: <?php echo h($pages[$page]); ?></h1>
  </div>
  <div class="bl-head-actions">
    <a class="btn-secondary" href="builder.php?page=<?php echo urlencode($page); ?>&amp;lang=en">Open in the builder</a>
  </div>
</div>
<?php if ($flash): ?><div class="alert alert-<?php echo h($flash[0]); ?>"><?php echo h($flash[1]); ?></div><?php endif; ?>

<div class="bl-app" style="grid-template-columns: 430px minmax(0,1fr);">
  <aside class="bl-side">
    <div class="bl-count" style="padding-top:12px"><?php echo count($versions); ?> version<?php echo count($versions) === 1 ? '' : 's'; ?>, kept <?php echo (int) $settings['days']; ?> days (up to <?php echo (int) $settings['max']; ?>). Each save adds one.</div>
    <ul class="bl-list" role="listbox" aria-label="Versions">
    <?php if (!$versions): ?><li class="bl-empty">No version yet. The first save of this page creates one.</li><?php endif; ?>
    <?php foreach ($versions as $i => $v): ?>
      <li class="bl-item" role="option" aria-selected="<?php echo $v['id'] === $sel ? 'true' : 'false'; ?>" style="flex-wrap:wrap;">
        <a href="history.php?page=<?php echo urlencode($page); ?>&amp;v=<?php echo h($v['id']); ?>&amp;lang=<?php echo h($lang); ?>" style="flex:1;min-width:0;text-decoration:none;color:inherit;">
          <div class="bl-name"><?php echo h(date('M j, Y · H:i', strtotime($v['time']))); ?><?php echo $i === 0 ? ' <span class="you-tag">current</span>' : ''; ?></div>
          <div class="bl-desc" style="white-space:normal"><?php echo h($v['summary']); ?></div>
          <div class="bl-desc"><?php echo $v['user'] !== '' ? 'by ' . h($v['user']) . ' · ' : ''; ?><?php echo h($v['note']); ?></div>
        </a>
        <?php if ($i > 0): ?>
        <form method="post" onsubmit="return confirm('Put this version back? The current page is kept in the history, so you can undo.');">
          <?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="restore"><input type="hidden" name="page" value="<?php echo h($page); ?>"><input type="hidden" name="v" value="<?php echo h($v['id']); ?>">
          <button type="submit" class="btn-secondary" style="padding:4px 9px;font-size:.8rem;">Restore</button>
        </form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
    </ul>
  </aside>
  <section class="bl-main">
    <div class="bl-toolbar">
      <div class="bl-title">Preview of this version</div>
      <div class="bl-seg">
        <?php foreach ($languages as $code => $name): ?>
          <button type="button" data-lang="<?php echo h($code); ?>" aria-pressed="<?php echo $code === $lang ? 'true' : 'false'; ?>"><?php echo h(strtoupper($code)); ?></button>
        <?php endforeach; ?>
      </div>
    </div>
    <div style="flex:1;min-height:0;background:#444345;">
      <?php if ($sel !== '' && hs_load($page, $sel)): ?>
      <iframe id="hs-frame" title="Preview" style="width:100%;height:100%;border:0;"
              src="history-preview.php?page=<?php echo urlencode($page); ?>&amp;v=<?php echo h($sel); ?>&amp;lang=<?php echo h($lang); ?>"></iframe>
      <?php else: ?><div class="bl-note">Nothing to preview yet.</div><?php endif; ?>
    </div>
  </section>
</div>
<script>
document.querySelectorAll('.bl-seg button[data-lang]').forEach(function (b) {
  b.addEventListener('click', function () {
    var f = document.getElementById('hs-frame'); if (!f) return;
    document.querySelectorAll('.bl-seg button[data-lang]').forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); });
    f.src = f.src.replace(/lang=[a-z]+/, 'lang=' + b.getAttribute('data-lang'));
  });
});
</script>
<?php require __DIR__ . '/includes/layout-footer.php'; ?>
