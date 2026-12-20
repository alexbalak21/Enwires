<h1><?= enw_e($page['label']) ?> — settings</h1>
<p><a href="/admin/pages/<?= enw_e($page['key']) ?>">← Edit content</a></p>
<form method="post" class="panel"><input type="hidden" name="_csrf" value="<?= enw_e($csrf) ?>">
<label>Name<input name="label" value="<?= enw_e($page['label']) ?>" required></label>
<label class="check"><input type="checkbox" name="noindex" value="1" <?= $page['noindex'] ? 'checked' : '' ?>> Keep out of search engines and the sitemap</label>
<?php if ($page['has_url']): ?><fieldset><legend>Addresses</legend>
<p class="hint">Leave a language empty to use the English address. Changing the address of a published page creates a 301 redirect from the old one.</p>
<?php foreach ($languages as $c => $l): ?><label><?= enw_e($l['name']) ?> <code>/<?= enw_e($l['prefix']) ?></code><input name="slug[<?= enw_e($c) ?>]" value="<?= enw_e($page['slugs'][$c] ?? '') ?>" <?= $page['key'] === 'home' ? 'readonly' : '' ?>></label><?php endforeach; ?></fieldset><?php endif; ?>
<button class="primary" name="action" value="save">Save settings</button></form>
<?php if (!$page['is_system']): ?>
<form method="post" class="panel"><input type="hidden" name="_csrf" value="<?= enw_e($csrf) ?>"><h2><?= $page['status'] === 'archived' ? 'Restore' : 'Archive' ?></h2>
<?php if ($page['status'] === 'archived'): ?><button name="action" value="unarchive">Restore as draft</button>
<?php else: ?>
<?php if ($linked): ?><p class="flash err">Still linked from: <?= enw_e(implode(', ', $linked)) ?></p><label class="check"><input type="checkbox" name="confirm_linked" value="1"> Archive anyway</label><?php endif; ?>
<label>Redirect the old address to <select name="redirect_to"><option value="">(nothing)</option><?php foreach (\Enwires\Service\Pages::all() as $k => $p): if ($k !== $page['key'] && $p['has_url'] && $p['status'] === 'published'): ?><option value="<?= enw_e($k) ?>"><?= enw_e($p['label']) ?></option><?php endif; endforeach; ?></select></label>
<button class="danger" name="action" value="archive" data-confirm="Archive this page? It will leave the public site.">Archive page</button><?php endif; ?></form>
<?php endif; ?>
