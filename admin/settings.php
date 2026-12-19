<?php
// Settings: languages, the HTML block's safety mode, history retention, and the version.
require_once __DIR__ . '/includes/auth.php';
admin_require_login();
require_once __DIR__ . '/includes/history-store.php';
require_once dirname(__DIR__) . '/includes/version.php';

function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf()) {
        $_SESSION['st_flash'] = ['error', 'Your session expired — please try again.'];
    } else {
        $a = $_POST['action'] ?? '';
        if ($a === 'languages') {
            $ok = enw_language_settings_save((array) ($_POST['enabled'] ?? []), (array) ($_POST['order'] ?? []), (array) ($_POST['justify'] ?? []));
            if ($ok) enw_cache_purge();
            $_SESSION['st_flash'] = $ok ? ['success', 'Languages saved.'] : ['error', 'Could not write content/languages.json (is content/ writable?).'];
        } elseif ($a === 'html') {
            $mode = ($_POST['mode'] ?? '') === 'trusted' ? 'trusted' : 'safe';
            $ok = enw_html_set_mode($mode);
            if ($ok) enw_cache_purge();
            $_SESSION['st_flash'] = $ok ? ['success', $mode === 'trusted' ? 'HTML blocks are now printed exactly as typed (trusted mode).' : 'HTML blocks are cleaned again (safe mode).'] : ['error', 'Could not write data/html-settings.json.'];
        } elseif ($a === 'history') {
            $ok = hs_settings_save((int) ($_POST['days'] ?? 365), (int) ($_POST['max'] ?? 200));
            $_SESSION['st_flash'] = $ok ? ['success', 'History settings saved.'] : ['error', 'Could not write data/history-settings.json.'];
        }
    }
    header('Location: settings.php');
    exit;
}
$flash = $_SESSION['st_flash'] ?? null;
unset($_SESSION['st_flash']);

$known = enw_known_languages();
$set = enw_language_settings();
$hs = hs_settings();
$mode = enw_html_mode();
$pageTitle = 'Settings';
require __DIR__ . '/includes/layout-header.php';
?>
<a href="index.php" class="back-link">&larr; Back to dashboard</a>
<h1>Settings</h1>
<?php if ($flash): ?><div class="alert alert-<?php echo h($flash[0]); ?>"><?php echo h($flash[1]); ?></div><?php endif; ?>

<div class="panel">
  <h2>Languages</h2>
  <p class="field-hint">Visitors only see the enabled languages. A disabled language keeps its content, so you can switch it back on later. English is always on: it is the fallback for texts that are not translated yet.</p>
  <form method="post" id="lang-form">
    <?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="languages">
    <table class="users-table" id="lang-table">
      <thead><tr><th>Language</th><th>Enabled</th><th>Justified text</th><th>Order</th></tr></thead>
      <tbody>
      <?php foreach ($set['order'] as $code): $m = $known[$code]; ?>
        <tr data-code="<?php echo h($code); ?>">
          <td><strong><?php echo h($m['name']); ?></strong> <span class="field-hint">/<?php echo h($m['prefix']); ?></span>
            <input type="hidden" name="order[]" value="<?php echo h($code); ?>"></td>
          <td><input type="checkbox" name="enabled[<?php echo h($code); ?>]" value="1" <?php echo $set['enabled'][$code] ? 'checked' : ''; ?> <?php echo $code === 'en' ? 'disabled' : ''; ?> aria-label="Enable <?php echo h($m['name']); ?>"></td>
          <td><input type="checkbox" name="justify[<?php echo h($code); ?>]" value="1" <?php echo $set['justify'][$code] ? 'checked' : ''; ?> aria-label="Justify text in <?php echo h($m['name']); ?>"></td>
          <td><?php if ($code !== 'en'): ?><button type="button" class="link-button" data-move="-1">↑</button> <button type="button" class="link-button" data-move="1">↓</button><?php else: ?><span class="field-hint">first</span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <p class="field-hint">Justified text suits Korean, Chinese and Japanese. For French and English it makes uneven gaps between words, especially on mobile, so it is off by default.</p>
    <p class="field-hint">A newly enabled language shows the English text wherever a translation is missing. Translate pages in the builder (language buttons at the top).</p>
    <button type="submit" class="btn-primary">Save languages</button>
  </form>
</div>

<div class="panel">
  <h2>HTML block</h2>
  <form method="post">
    <?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="html">
    <label class="pg-inline"><input type="radio" name="mode" value="safe" <?php echo $mode === 'safe' ? 'checked' : ''; ?>>
      <strong>Safe</strong> (recommended): headings, lists, tables, links, images, styled text. Scripts, iframes, forms and event handlers are removed.</label>
    <label class="pg-inline"><input type="radio" name="mode" value="trusted" <?php echo $mode === 'trusted' ? 'checked' : ''; ?>>
      <strong>Trusted</strong>: HTML blocks are printed exactly as typed, including scripts and embeds. Anyone who can log in can then run code on your site and your visitors' browsers. Only choose this if you trust every account.</label>
    <button type="submit" class="btn-secondary">Save</button>
  </form>
  <p class="field-hint">Ordinary text fields are always cleaned, whatever this setting says.</p>
</div>

<div class="panel">
  <h2>Page history</h2>
  <form method="post">
    <?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="history">
    <div class="pg-slug-row"><label for="hs_days" style="width:auto">Keep versions for</label><input type="number" id="hs_days" name="days" min="7" max="3650" value="<?php echo (int) $hs['days']; ?>" style="max-width:90px"> days</div>
    <div class="pg-slug-row"><label for="hs_max" style="width:auto">and at most</label><input type="number" id="hs_max" name="max" min="10" max="1000" value="<?php echo (int) $hs['max']; ?>" style="max-width:90px"> versions per page</div>
    <p class="field-hint">The ten most recent versions of a page are always kept. Images and videos are files and are not part of the history.</p>
    <button type="submit" class="btn-secondary">Save</button>
  </form>
</div>

<div class="panel">
  <h2>Version</h2>
  <p>Enwires CMS <strong><?php echo h(ENW_VERSION); ?></strong> (data format <?php echo (int) ENW_SCHEMA; ?>, installed data: <?php echo enw_data_schema() ?: 'not recorded'; ?>).
    <?php if (enw_upgrade_needed()): ?><strong style="color:#b31000">An upgrade is waiting.</strong><?php endif; ?>
    <a href="upgrade.php">Server check and upgrade</a> · <a href="performance.php">Performance</a></p>
</div>

<script>
document.querySelectorAll('#lang-table [data-move]').forEach(function (b) {
  b.addEventListener('click', function () {
    var row = b.closest('tr'), dir = parseInt(b.getAttribute('data-move'), 10);
    var sib = dir < 0 ? row.previousElementSibling : row.nextElementSibling;
    if (!sib || sib.getAttribute('data-code') === 'en') return;       // English stays first
    if (dir < 0) row.parentNode.insertBefore(row, sib); else row.parentNode.insertBefore(sib, row);
  });
});
</script>
<?php require __DIR__ . '/includes/layout-footer.php'; ?>
