<?php
// Server check and upgrade. Safe to run as often as you like: it only creates what is missing.
require_once __DIR__ . '/includes/auth.php';
admin_require_login();
require_once __DIR__ . '/includes/history-store.php';
require_once __DIR__ . '/includes/pages-store.php';
require_once dirname(__DIR__) . '/includes/version.php';

function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
$root = dirname(__DIR__);

function up_checks($root) {
    $c = [];
    $c[] = ['PHP version', PHP_VERSION, version_compare(PHP_VERSION, '7.4', '>='), 'PHP 7.4 or newer is required.'];
    foreach (['json' => 'required', 'mbstring' => 'required (texts)', 'gd' => 'required (image uploads)', 'fileinfo' => 'required (upload checks)',
              'pdo_sqlite' => 'required (admin accounts)', 'iconv' => 'used for addresses and file names', 'dom' => 'needed to accept SVG uploads'] as $ext => $why) {
        $c[] = ['PHP extension ' . $ext, extension_loaded($ext) ? 'loaded' : 'missing', extension_loaded($ext), $why];
    }
    foreach (['content', 'data', 'data/backups', 'data/versions', 'data/cache', 'assets/img', 'assets/video'] as $d) {
        $p = $root . '/' . $d;
        $ok = is_dir($p) ? is_writable($p) : (is_writable(dirname($p)));
        $c[] = ['Folder ' . $d . '/', is_dir($p) ? (is_writable($p) ? 'writable' : 'NOT writable') : 'will be created', $ok, 'The web server must be able to write here.'];
    }
    $c[] = ['upload_max_filesize / post_max_size', ini_get('upload_max_filesize') . ' / ' . ini_get('post_max_size'), true, 'Videos are uploaded in pieces, so these can stay small.'];
    return $c;
}

$ran = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && admin_verify_csrf() && ($_POST['action'] ?? '') === 'upgrade') {
    foreach (['content', 'data', 'data/backups', 'data/versions', 'data/cache', 'assets/video'] as $d) {
        if (!is_dir($root . '/' . $d)) @mkdir($root . '/' . $d, 0775, true);
    }
    if (!is_file(ENW_LANGUAGES_FILE)) enw_language_settings_save([], enw_known_langs(), []);   // defaults: fr, zh, ja on; ko off
    if (!is_file(ENW_PAGES_FILE)) ps_save_pages(enw_pages_all());
    foreach (array_keys(enw_block_pages()) as $page) hs_ensure_baseline($page);               // first history version of every page
    enw_cache_purge();
    @file_put_contents($root . '/data/version.json', json_encode(['version' => ENW_VERSION, 'schema' => ENW_SCHEMA, 'time' => date('c'), 'user' => admin_current_user()], JSON_PRETTY_PRINT) . "\n", LOCK_EX);
    $ran = true;
}

$checks = up_checks($root);
$bad = array_filter($checks, fn($c) => !$c[2]);
$pageTitle = 'Upgrade';
require __DIR__ . '/includes/layout-header.php';
?>
<a href="settings.php" class="back-link">&larr; Settings</a>
<h1>Server check and upgrade</h1>
<p class="subtitle">Code version <strong><?php echo h(ENW_VERSION); ?></strong>. Installed data: <?php echo enw_data_schema() ? 'format ' . enw_data_schema() : 'never upgraded'; ?>.</p>
<?php if ($ran): ?><div class="alert alert-success">Upgrade done. History has its first version of every page, the cache is empty, and the version is recorded.</div><?php endif; ?>
<?php if (enw_upgrade_needed() && !$ran): ?><div class="alert alert-error">The installed data is older than this code. Press <em>Run the upgrade</em> below (back up <code>content/</code>, <code>data/</code> and <code>assets/</code> first).</div><?php endif; ?>

<div class="panel">
  <table class="users-table">
    <thead><tr><th>Check</th><th>Result</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($checks as $c): ?>
      <tr><td><?php echo h($c[0]); ?></td><td><?php echo h($c[1]); ?></td>
          <td><?php echo $c[2] ? '<span style="color:#2e7d32">✓</span>' : '<strong style="color:#b31000">✗ ' . h($c[3]) . '</strong>'; ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php if ($bad): ?><p class="field-hint">Fix the ✗ items on the server (or ask your host), then reload this page.</p><?php endif; ?>
  <form method="post" style="margin-top:14px">
    <?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="upgrade">
    <button type="submit" class="btn-primary">Run the upgrade</button>
    <span class="field-hint">Creates missing folders, saves the version, takes the first history version of each page and empties the cache. Nothing is deleted or changed in your content. Safe to repeat.</span>
  </form>
</div>
<?php require __DIR__ . '/includes/layout-footer.php'; ?>
