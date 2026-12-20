<h1>Messages</h1>
<?php if (!$rows): ?><p>No messages yet.</p><?php endif; ?>
<?php foreach ($rows as $m): ?><article class="panel msg <?= $m['read_at'] ? '' : 'unread' ?>">
<h2><?= enw_e($m['subject'] ?: '(no subject)') ?></h2>
<p class="hint"><?= enw_e($m['created_at']) ?> UTC · <?= enw_e($m['name']) ?> · <a href="mailto:<?= enw_e($m['email']) ?>"><?= enw_e($m['email']) ?></a><?= $m['phone'] ? ' · ' . enw_e($m['phone']) : '' ?> · <?= enw_e((string) $m['lang']) ?> · email notification: <strong class="<?= $m['mail_status'] === 'sent' ? 'good' : 'bad' ?>"><?= enw_e($m['mail_status']) ?></strong></p>
<p class="pre"><?= enw_e($m['message']) ?></p>
<form method="post" action="/admin/inbox/<?= (int) $m['id'] ?>" class="inline"><input type="hidden" name="_csrf" value="<?= enw_e($csrf) ?>"><?php if (!$m['read_at']): ?><button name="action" value="read">Mark as read</button><?php endif; ?> <button class="danger" name="action" value="delete" data-confirm="Delete this message for good?">Delete</button></form></article>
<?php endforeach; ?>
