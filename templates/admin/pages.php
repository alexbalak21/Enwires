<h1>Pages</h1>
<table><thead><tr><th>Page</th><th>Address</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($pages as $k => $p): $slug = $p['has_url'] ? '/' . ($p['slugs']['en'] ?? '') : '—'; ?>
<tr><td><a href="/admin/pages/<?= enw_e($k) ?>"><?= enw_e($p['label']) ?></a></td><td><code><?= enw_e($slug) ?></code></td>
<td><?= enw_e($p['status']) ?><?= \Enwires\Service\Pages::hasUnpublishedChanges($p) && $p['status'] !== 'archived' ? ' <span class="tag">unpublished changes</span>' : '' ?></td>
<td><a href="/admin/pages/<?= enw_e($k) ?>/settings">Settings</a> · <a href="/admin/pages/<?= enw_e($k) ?>/history">History</a></td></tr>
<?php endforeach; ?></tbody></table>
<form method="post" action="/admin/pages/new" class="panel row"><input type="hidden" name="_csrf" value="<?= enw_e($csrf) ?>">
<h2>New page</h2><label>Name<input name="label" required maxlength="80"></label><label>Address (English)<input name="slug" pattern="[a-z0-9-]*" placeholder="about-us"></label><button class="primary">Create draft</button></form>
