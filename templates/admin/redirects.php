<h1>Redirects</h1>
<table><thead><tr><th>From</th><th>Language</th><th>To</th><th>Code</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><code>/<?= enw_e($r['from_path']) ?></code><?= $r['is_auto'] ? ' <span class="tag">automatic</span>' : '' ?></td><td><?= enw_e($r['lang'] ?? 'all') ?></td><td><?= enw_e($r['target_page_key'] ? 'page: ' . $r['target_page_key'] : $r['target_url']) ?></td><td><?= (int) $r['code'] ?></td>
<td><form method="post" class="inline"><input type="hidden" name="_csrf" value="<?= enw_e($csrf) ?>"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="link" name="action" value="delete">Delete</button></form></td></tr><?php endforeach; ?></tbody></table>
<form method="post" class="panel row"><input type="hidden" name="_csrf" value="<?= enw_e($csrf) ?>"><h2>Add a redirect</h2>
<label>Old address<input name="from" required placeholder="/old-page"></label>
<label>Language<select name="lang"><option value="">All</option><?php foreach ($languages as $c => $l): ?><option value="<?= enw_e($c) ?>"><?= enw_e($l['name']) ?></option><?php endforeach; ?></select></label>
<label>Send to<select name="target"><?php foreach ($pages as $k => $p): if ($p['has_url'] && $p['status'] === 'published'): ?><option value="page:<?= enw_e($k) ?>"><?= enw_e($p['label']) ?></option><?php endif; endforeach; ?></select></label>
<label>Code<select name="code"><option value="301">301 permanent</option><option value="302">302 temporary</option></select></label><button class="primary">Add</button></form>
