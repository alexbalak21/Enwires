<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title><?= enw_e($title) ?> · Enwires admin</title>
<link rel="stylesheet" href="<?= enw_e(enw_asset('admin/admin.css')) ?>"></head>
<body>
<header class="top">
  <a class="brand" href="/admin/">Enwires <span>admin</span></a>
  <nav aria-label="Admin">
    <a href="/admin/pages">Pages</a><a href="/admin/media">Images</a><a href="/admin/inbox">Messages</a>
    <?php if ($user['role'] === 'admin'): ?><a href="/admin/site">Site settings</a><a href="/admin/redirects">Redirects</a><a href="/admin/users">Users</a><a href="/admin/health">Health</a><?php endif; ?>
  </nav>
  <form method="post" action="/admin/logout" class="inline"><input type="hidden" name="_csrf" value="<?= enw_e($csrf) ?>"><span class="who"><?= enw_e($user['name']) ?></span> <button class="link">Sign out</button></form>
</header>
<main class="admin">
<?php foreach ($flash as [$kind, $msg]): ?>
  <div class="flash <?= $kind === 'ok' ? 'ok' : 'err' ?>" role="status"><?php foreach ((array) $msg as $m): ?><p><?= enw_e($m) ?></p><?php endforeach; ?></div>
<?php endforeach; ?>
<?= $body ?>
</main>
<script src="<?= enw_e(enw_asset('admin/admin.js')) ?>" defer></script>
</body></html>
