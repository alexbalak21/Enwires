<?php
// Redirect manager: send an old or retired address to a page, a path or another site.
// Redirects marked "auto" were created by the page builder when an address changed.
require_once __DIR__ . '/includes/auth.php';
admin_require_login();
require_once __DIR__ . '/includes/pages-store.php';

function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
$languages = ['*' => 'All languages'] + enw_admin_languages();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf()) {
        $_SESSION['rd_flash'] = ['error', 'Your session expired — please try again.'];
    } elseif (($_POST['action'] ?? '') === 'add') {
        $to = trim((string) ($_POST['to_kind'] ?? '')) === 'page'
            ? 'page:' . (string) ($_POST['to_page'] ?? '')
            : trim((string) ($_POST['to_url'] ?? ''));
        $r = ps_redirect_add($_POST['from'] ?? '', (string) ($_POST['lang'] ?? '*'), $to, $_POST['code'] ?? 301);
        $_SESSION['rd_flash'] = $r['ok'] ? ['success', 'Redirect added.'] : ['error', $r['error']];
    } elseif (($_POST['action'] ?? '') === 'delete') {
        ps_redirect_delete((string) ($_POST['id'] ?? ''));
        $_SESSION['rd_flash'] = ['success', 'Redirect deleted.'];
    }
    header('Location: redirects.php');
    exit;
}
$flash = $_SESSION['rd_flash'] ?? null;
unset($_SESSION['rd_flash']);

// "Test an address": what would a visitor get?
$testResult = null;
$test = isset($_GET['test']) ? trim((string) $_GET['test']) : '';
if ($test !== '') {
    $path = '/' . trim((string) parse_url($test, PHP_URL_PATH), '/');
    $lg = 'en';
    $rest = ltrim($path, '/');
    if (preg_match('#^(' . implode('|', array_diff(enw_page_langs(), ['en'])) . ')(?:/(.*))?$#', $rest, $m)) { $lg = $m[1]; $rest = $m[2] ?? ''; }
    $rest = strtolower(trim($rest, '/'));
    $k = enw_page_find($lg, $rest, true);
    if ($k !== null) {
        $pg = enw_page_get($k);
        $testResult = $pg['status'] === 'published'
            ? 'Shows the page "' . $pg['label'] . '".'
            : 'The page "' . $pg['label'] . '" exists but is a ' . $pg['status'] . ': visitors get a 404.';
    } elseif (($red = enw_redirect_find($lg, $rest)) !== null) {
        $testResult = 'Redirects (' . $red['code'] . ') to ' . enw_redirect_target_url($red['to'], $lg);
    } else {
        $testResult = 'Not found (404).';
    }
}

$pagesAll = enw_pages_all();
$list = enw_redirects_all();
$pageTitle = 'Redirects';
require __DIR__ . '/includes/layout-header.php';
?>

<a href="pages.php" class="back-link">&larr; Back to pages</a>
<h1>Redirects</h1>
<p class="subtitle">When a visitor opens an old address, send them to the right page.</p>

<?php if ($flash): ?><div class="alert alert-<?php echo h($flash[0]); ?>"><?php echo h($flash[1]); ?></div><?php endif; ?>

<div class="panel">
  <table class="users-table">
    <thead><tr><th>Old address</th><th>Language</th><th>Goes to</th><th>Type</th><th></th></tr></thead>
    <tbody>
    <?php if (!$list): ?><tr><td colspan="5" class="field-hint">No redirects yet.</td></tr><?php endif; ?>
    <?php foreach ($list as $r): ?>
      <?php
        $ok = enw_redirect_target_ok($r['to']);
        $dest = strpos($r['to'], 'page:') === 0 ? ('Page: ' . ($pagesAll[substr($r['to'], 5)]['label'] ?? substr($r['to'], 5))) : $r['to'];
      ?>
      <tr>
        <td><code>/<?php echo h($r['from']); ?></code><?php echo $r['auto'] ? ' <span class="you-tag">auto</span>' : ''; ?></td>
        <td><?php echo h($r['lang'] === '*' ? 'All' : strtoupper($r['lang'])); ?></td>
        <td><?php echo h($dest); ?><?php echo $ok ? '' : ' <span class="field-hint">(target no longer exists, ignored)</span>'; ?></td>
        <td><?php echo (int) $r['code']; ?></td>
        <td class="users-table-actions">
          <form method="post" style="display:inline;" onsubmit="return confirm('Delete this redirect?');">
            <?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo h($r['id']); ?>">
            <button type="submit" class="link-button">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="panel">
  <h2>Add a redirect</h2>
  <form method="post">
    <?php echo admin_csrf_field(); ?>
    <input type="hidden" name="action" value="add">
    <div class="field">
      <label class="field-label" for="from">Old address</label>
      <div class="pg-slug-row"><span class="pg-slug-prefix">/</span><input type="text" id="from" name="from" required placeholder="old-offer" maxlength="120"></div>
    </div>
    <div class="field">
      <label class="field-label" for="lang">Language</label>
      <select id="lang" name="lang"><?php foreach ($languages as $c => $n): ?><option value="<?php echo h($c); ?>"><?php echo h($n); ?></option><?php endforeach; ?></select>
    </div>
    <div class="field">
      <span class="field-label">Send visitors to</span>
      <label class="pg-inline"><input type="radio" name="to_kind" value="page" checked> A page:
        <select name="to_page"><?php foreach ($pagesAll as $k => $p): if (!$p['url'] || $p['status'] === 'archived') continue; ?><option value="<?php echo h($k); ?>"><?php echo h($p['label']); ?></option><?php endforeach; ?></select>
      </label>
      <label class="pg-inline"><input type="radio" name="to_kind" value="url"> A path or another site:
        <input type="text" name="to_url" placeholder="/some-path or https://example.com" style="width:300px;max-width:100%;">
      </label>
    </div>
    <div class="field">
      <label class="field-label" for="code">Type</label>
      <select id="code" name="code"><option value="301">301 permanent (recommended)</option><option value="302">302 temporary</option></select>
    </div>
    <button type="submit" class="btn-primary">Add redirect</button>
  </form>
</div>

<div class="panel">
  <h2>Test an address</h2>
  <form method="get">
    <div class="field">
      <input type="text" name="test" value="<?php echo h($test); ?>" placeholder="/fr/old-offer" style="max-width:340px;">
    </div>
    <button type="submit" class="btn-secondary">What happens here?</button>
  </form>
  <?php if ($testResult !== null): ?><p><strong><?php echo h($testResult); ?></strong></p><?php endif; ?>
</div>

<?php require __DIR__ . '/includes/layout-footer.php'; ?>
