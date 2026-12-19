<?php
// Page builder: create, rename, set addresses per language, publish / hide, duplicate,
// archive and delete pages. The CONTENT of a page is edited in the block builder (builder.php).
require_once __DIR__ . '/includes/auth.php';
admin_require_login();
require_once __DIR__ . '/includes/pages-store.php';

function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
$languages = enw_admin_languages();

function pg_flash($type, $text) { $_SESSION['pg_flash'] = ['type' => $type, 'text' => $text]; }
function pg_go($qs = '') { header('Location: pages.php' . $qs); exit; }

// --- actions (POST, then redirect so a refresh never repeats them) -------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf()) {
        pg_flash('error', 'Your session expired — please try again.');
        pg_go();
    }
    $action = $_POST['action'] ?? '';
    $key = (string) ($_POST['key'] ?? '');

    if ($action === 'create') {
        $r = ps_create_page($_POST['label'] ?? '', $_POST['slug'] ?? '', (string) ($_POST['copy_from'] ?? ''));
        if ($r['ok']) {
            pg_flash('success', 'Page created as a draft. Add its blocks, then publish it.');
            header('Location: builder.php?page=' . urlencode($r['key']) . '&lang=en');
            exit;
        }
        pg_flash('error', $r['error']);
        pg_go();
    }
    if ($action === 'update') {
        $r = ps_update_page($key, [
            'label'   => $_POST['label'] ?? '',
            'slugs'   => (isset($_POST['slugs']) && is_array($_POST['slugs'])) ? $_POST['slugs'] : [],
            'status'  => $_POST['status'] ?? '',
            'noindex' => !empty($_POST['noindex']),
        ]);
        pg_flash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'Saved. If an address changed, the old one now redirects to the new one.' : $r['error']);
        pg_go('?edit=' . urlencode($key));
    }
    if ($action === 'replace') {
        $r = ps_replace_content((string) ($_POST['target'] ?? ''), (string) ($_POST['source'] ?? ''), !empty($_POST['archive_source']));
        pg_flash($r['ok'] ? (isset($r['warning']) ? 'error' : 'success') : 'error',
                 $r['ok'] ? ($r['warning'] ?? 'Content replaced. The previous content is in the page\'s History if you need it back.') : $r['error']);
        pg_go();
    }
    if ($action === 'duplicate') {
        $src = enw_page_get($key);
        if (!$src || !$src['url']) {
            pg_flash('error', 'This page cannot be duplicated.');
            pg_go();
        }
        $base = ($src['slugs']['en'] ?? '') !== '' ? $src['slugs']['en'] : 'home';
        $slug = $base . '-copy';
        for ($i = 2; enw_slug_problem(null, 'en', $slug) !== null && $i < 50; $i++) {
            $slug = $base . '-copy-' . $i;
        }
        $r = ps_create_page($src['label'] . ' (copy)', $slug, $key);
        pg_flash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'Duplicated as a draft.' : $r['error']);
        pg_go($r['ok'] ? '?edit=' . urlencode($r['key']) : '');
    }
    if ($action === 'archive') {
        $r = ps_archive_page($key, (string) ($_POST['redirect_to'] ?? ''));
        pg_flash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'Page archived. It is no longer online.' : $r['error']);
        pg_go();
    }
    if ($action === 'restore') {
        $r = ps_restore_page($key);
        pg_flash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'Page restored as a draft.' : $r['error']);
        pg_go($r['ok'] ? '?edit=' . urlencode($key) : '');
    }
    if ($action === 'delete') {
        $r = ps_delete_page($key);
        pg_flash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'Page deleted for good.' : $r['error']);
        pg_go();
    }
    pg_go();
}

$flash = $_SESSION['pg_flash'] ?? null;
unset($_SESSION['pg_flash']);

$all = enw_pages_all();
$edit = isset($_GET['edit']) ? (string) $_GET['edit'] : '';
$editPage = ($edit !== '' && isset($all[$edit]) && $all[$edit]['status'] !== 'archived' && $all[$edit]['url']) ? $all[$edit] : null;

$pageTitle = $editPage ? 'Page settings' : 'Pages';
require __DIR__ . '/includes/layout-header.php';
?>

<?php if ($flash): ?>
  <div class="alert alert-<?php echo h($flash['type']); ?>"><?php echo h($flash['text']); ?></div>
<?php endif; ?>

<?php if ($editPage): $res = ps_resolved_slugs($edit); $used = ps_used_by($edit); ?>

  <a href="pages.php" class="back-link">&larr; Back to pages</a>
  <h1><?php echo h($editPage['label']); ?> <span class="you-tag"><?php echo h($editPage['status']); ?></span></h1>
  <p class="subtitle">
    Settings of this page. Its <strong>content</strong> is edited in the block builder:
    <?php foreach ($languages as $code => $name): ?>
      <a href="builder.php?page=<?php echo urlencode($edit); ?>&amp;lang=<?php echo $code; ?>"><?php echo h($name); ?></a><?php echo $code !== 'ja' ? ' · ' : ''; ?>
    <?php endforeach; ?>
  </p>

  <div class="panel">
    <form method="post">
      <?php echo admin_csrf_field(); ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="key" value="<?php echo h($edit); ?>">

      <div class="field">
        <label class="field-label" for="label">Name (admin and default menu text)</label>
        <input type="text" id="label" name="label" value="<?php echo h($editPage['label']); ?>" maxlength="80" required>
      </div>

      <?php if ($edit !== 'home'): ?>
      <div class="field">
        <span class="field-label">Address (URL) per language</span>
        <?php foreach ($languages as $code => $name): $own = $editPage['slugs'][$code] ?? ''; ?>
          <div class="pg-slug-row">
            <label for="slug_<?php echo $code; ?>"><?php echo h($name); ?></label>
            <span class="pg-slug-prefix">/<?php echo h(enw_lang_prefix($code)); ?></span>
            <input type="text" id="slug_<?php echo $code; ?>" name="slugs[<?php echo $code; ?>]" value="<?php echo h($own); ?>"
                   placeholder="<?php echo $code === 'en' ? '' : h($editPage['slugs']['en'] ?? ''); ?>" maxlength="60" <?php echo $code === 'en' ? 'required' : ''; ?>
                   pattern="[a-z0-9]+(-[a-z0-9]+)*">
          </div>
        <?php endforeach; ?>
        <p class="field-hint">Lower-case letters, digits and dashes. Leave another language empty to use the English address. When you change an address, the old one keeps working (automatic redirect).</p>
      </div>
      <?php else: ?>
      <p class="field-hint">The home page always lives at the root of each language (<code>/</code>, <code>/fr/</code> ...).</p>
      <?php endif; ?>

      <?php if (!$editPage['system']): ?>
      <div class="field">
        <span class="field-label">Visibility</span>
        <label class="pg-inline"><input type="radio" name="status" value="draft" <?php echo $editPage['status'] === 'draft' ? 'checked' : ''; ?>> Draft: only you can see it (in the builder preview)</label>
        <label class="pg-inline"><input type="radio" name="status" value="published" <?php echo $editPage['status'] === 'published' ? 'checked' : ''; ?>> Published: visible to everyone</label>
      </div>
      <?php endif; ?>

      <div class="field">
        <label class="pg-inline"><input type="checkbox" name="noindex" value="1" <?php echo $editPage['noindex'] ? 'checked' : ''; ?>> Hide from search engines and the sitemap</label>
      </div>

      <div class="form-actions">
        <button type="submit" class="btn-primary">Save settings</button>
        <?php if ($editPage['status'] === 'published'): ?>
          <?php foreach ($res as $l => $s): ?>
            <a class="btn-secondary" href="<?php echo h(ps_url_path($l, $s)); ?>" target="_blank" rel="noopener">View <?php echo strtoupper($l); ?></a>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <?php if (!$editPage['system']): ?>
  <div class="panel">
    <h2>Archive this page</h2>
    <?php if ($used): ?>
      <div class="alert alert-error">This page is still used by:
        <ul><?php foreach ($used as $u): ?><li><?php echo h($u); ?></li><?php endforeach; ?></ul>
        Those links will lead to a 404 page unless you remove them or choose a replacement below.
      </div>
    <?php endif; ?>
    <form method="post" onsubmit="return confirm('Archive this page? It goes offline.');">
      <?php echo admin_csrf_field(); ?>
      <input type="hidden" name="action" value="archive">
      <input type="hidden" name="key" value="<?php echo h($edit); ?>">
      <div class="field">
        <label class="field-label" for="redirect_to">Send its old address to</label>
        <select id="redirect_to" name="redirect_to">
          <option value="">Nothing (the old address becomes a 404)</option>
          <?php foreach ($all as $k => $p): if ($k === $edit || !$p['url'] || $p['status'] === 'archived') continue; ?>
            <option value="<?php echo h($k); ?>"><?php echo h($p['label']); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn-secondary">Archive page</button>
    </form>
  </div>
  <?php endif; ?>

<?php else: ?>

  <a href="index.php" class="back-link">&larr; Back to dashboard</a>
  <h1>Pages</h1>
  <p class="subtitle">Every page of the site. <a href="redirects.php">Redirects</a> · <a href="blocks.php">Block library</a></p>

  <div class="panel">
    <table class="users-table">
      <thead><tr><th>Page</th><th>Address</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($all as $k => $p): if ($p['status'] === 'archived' || $k === 'library') continue; $res = ps_resolved_slugs($k); ?>
        <tr>
          <td><?php echo h($p['admin_label']); ?><?php if ($p['system']): ?> <span class="you-tag">built-in</span><?php endif; ?></td>
          <td>
            <?php if (!$p['url']): ?>
              <span class="field-hint">shown for any unknown address</span>
            <?php else: ?>
              <?php
                $shown = [];
                foreach ($res as $l => $s) { $shown[$s][] = strtoupper($l); }
                foreach ($shown as $s => $ls) {
                    echo '<code>' . h(ps_url_path($ls[0] === 'EN' ? 'en' : strtolower($ls[0]), $s)) . '</code>';
                    if (count($shown) > 1) echo ' <span class="field-hint">' . h(implode('/', $ls)) . '</span>';
                    echo '<br>';
                }
              ?>
            <?php endif; ?>
          </td>
          <td><span class="you-tag"><?php echo h($p['status']); ?></span><?php echo $p['noindex'] && $p['url'] ? ' <span class="field-hint">noindex</span>' : ''; ?></td>
          <td class="users-table-actions">
            <a href="builder.php?page=<?php echo urlencode($k); ?>&amp;lang=en">Edit blocks</a>
            <a href="history.php?page=<?php echo urlencode($k); ?>">History</a>
            <?php if ($p['url']): ?><a href="pages.php?edit=<?php echo urlencode($k); ?>">Settings</a><?php endif; ?>
            <?php if ($p['url']): ?>
            <form method="post" style="display:inline;">
              <?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="duplicate"><input type="hidden" name="key" value="<?php echo h($k); ?>">
              <button type="submit" class="link-button">Duplicate</button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="panel">
    <h2>Go live: replace a page with another</h2>
    <p class="field-hint">Built-in pages (Home, Product, Contact) cannot take another page's address. Instead, copy the content of your new version into them: their address, menu entry and search ranking stay. The old content is kept in the page's History.</p>
    <form method="post" onsubmit="return confirm('Replace the content of the first page with a copy of the second? The old content stays in its History.');">
      <?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="replace">
      <div class="pg-slug-row"><label for="rp_target" style="width:auto">Replace the content of</label>
        <select id="rp_target" name="target"><?php foreach (enw_block_pages() as $k => $lab): if ($k === 'library' || $k === 'notfound') continue; ?><option value="<?php echo h($k); ?>"><?php echo h($lab); ?></option><?php endforeach; ?></select></div>
      <div class="pg-slug-row"><label for="rp_source" style="width:auto">with a copy of</label>
        <select id="rp_source" name="source"><?php foreach (enw_block_pages() as $k => $lab): if ($k === 'library') continue; ?><option value="<?php echo h($k); ?>"><?php echo h($lab); ?></option><?php endforeach; ?></select></div>
      <label class="pg-inline"><input type="checkbox" name="archive_source" value="1"> Then archive the second page and send its address to the first (when it is not a built-in page)</label>
      <button type="submit" class="btn-secondary">Replace content</button>
    </form>
  </div>

  <div class="panel">
    <h2>Add a page</h2>
    <form method="post">
      <?php echo admin_csrf_field(); ?>
      <input type="hidden" name="action" value="create">
      <div class="field">
        <label class="field-label" for="new_label">Name</label>
        <input type="text" id="new_label" name="label" maxlength="80" required placeholder="About us">
      </div>
      <div class="field">
        <label class="field-label" for="new_slug">Address (English)</label>
        <div class="pg-slug-row"><span class="pg-slug-prefix">/</span><input type="text" id="new_slug" name="slug" maxlength="60" placeholder="about-us" pattern="[a-z0-9]+(-[a-z0-9]+)*"></div>
        <p class="field-hint">Leave empty to build it from the name. You can give each language its own address afterwards. New pages start hidden from search engines: untick that in the page's settings when it goes live.</p>
      </div>
      <div class="field">
        <label class="field-label" for="copy_from">Start from</label>
        <select id="copy_from" name="copy_from">
          <option value="">An empty page</option>
          <?php foreach ($all as $k => $p): if (!$p['url'] || $p['status'] === 'archived') continue; ?>
            <option value="<?php echo h($k); ?>">A copy of: <?php echo h($p['label']); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn-primary">Create page</button>
    </form>
  </div>

  <?php $archived = array_filter($all, fn($p) => $p['status'] === 'archived'); ?>
  <?php if ($archived): ?>
  <div class="panel">
    <h2>Archived</h2>
    <table class="users-table">
      <tbody>
      <?php foreach ($archived as $k => $p): ?>
        <tr>
          <td><?php echo h($p['label']); ?></td>
          <td class="users-table-actions">
            <form method="post" style="display:inline;"><?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="restore"><input type="hidden" name="key" value="<?php echo h($k); ?>"><button type="submit" class="link-button">Restore</button></form>
            <form method="post" style="display:inline;" onsubmit="return confirm('Delete this page, its blocks and all translations for good? This cannot be undone.');"><?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="key" value="<?php echo h($k); ?>"><button type="submit" class="link-button">Delete for good</button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <script>
  // Build the address from the name while the address field is still empty.
  (function () {
    var label = document.getElementById('new_label'), slug = document.getElementById('new_slug'), touched = false;
    slug.addEventListener('input', function () { touched = true; });
    label.addEventListener('input', function () {
      if (touched) return;
      slug.value = label.value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    });
  })();
  </script>

<?php endif; ?>

<?php require __DIR__ . '/includes/layout-footer.php'; ?>
