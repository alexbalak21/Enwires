<h1>Dashboard</h1>
<form method="post" action="/admin/build" class="panel">
  <input type="hidden" name="_csrf" value="<?= enw_e($csrf) ?>">
  <h2>Public site</h2>
  <?php if ($run): ?><p>Last build: <strong class="<?= $run['status'] === 'ok' ? 'good' : 'bad' ?>"><?= enw_e($run['status']) ?></strong> on <?= enw_e($run['started_at']) ?> UTC — <?= (int) $run['pages'] ?> pages, <?= (int) $run['files'] ?> files, <?= (int) $run['duration_ms'] ?> ms.</p>
  <?php if ($run['error']): ?><pre class="err-box"><?= enw_e($run['error']) ?></pre><?php endif; ?>
  <?php else: ?><p>The site has not been built yet.</p><?php endif; ?>
  <?php if ($user['role'] === 'admin'): ?><button>Rebuild site</button><?php endif; ?>
</form>
<div class="panel"><h2>Waiting to be published</h2>
<?php if (!$drafts): ?><p>Nothing. Every page is published.</p><?php else: ?><ul><?php foreach ($drafts as $k => $p): ?><li><a href="/admin/pages/<?= enw_e($k) ?>"><?= enw_e($p['label']) ?></a></li><?php endforeach; ?></ul><?php endif; ?></div>
<div class="panel"><h2>Messages</h2>
<p><a href="/admin/inbox"><?= $unread ?> unread</a><?= $failedMail ? " — <strong class=\"bad\">$failedMail with a failed notification email</strong>" : '' ?></p></div>
