<h1><?= enw_e($page['label']) ?> — history</h1>
<p><a href="/admin/pages/<?= enw_e($page['key']) ?>">← Edit content</a></p>
<table><thead><tr><th>Version</th><th>Kind</th><th>Date (UTC)</th><th>By</th><th>Note</th><th></th></tr></thead><tbody>
<?php foreach ($versions as $v): ?><tr><td>#<?= (int) $v['id'] ?><?= (int) $v['id'] === (int) $page['published_version_id'] ? ' <span class="tag">live</span>' : '' ?></td><td><?= enw_e($v['kind']) ?></td><td><?= enw_e($v['created_at']) ?></td><td><?= enw_e((string) $v['author']) ?></td><td><?= enw_e((string) $v['note']) ?></td>
<td><a href="/admin/preview/<?= enw_e($page['key']) ?>/en?version=<?= (int) $v['id'] ?>" target="_blank" rel="noopener">Preview</a>
<form method="post" action="/admin/pages/<?= enw_e($page['key']) ?>/restore/<?= (int) $v['id'] ?>" class="inline"><input type="hidden" name="_csrf" value="<?= enw_e($csrf) ?>"><button class="link" data-confirm="Replace the draft with this version? The current draft is kept as a restore point.">Restore into draft</button></form></td></tr>
<?php endforeach; ?></tbody></table>
