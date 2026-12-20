<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
<title>Sign in · Enwires admin</title><link rel="stylesheet" href="<?= enw_e(enw_asset('admin/admin.css')) ?>"></head>
<body class="login">
<form method="post" action="/admin/login" class="card">
  <h1>Enwires admin</h1>
  <?php if ($error): ?><div class="flash err" role="alert"><p><?= enw_e($error) ?></p></div><?php endif; ?>
  <input type="hidden" name="_csrf" value="<?= enw_e($csrf) ?>">
  <label>Email<input type="email" name="email" required autofocus autocomplete="username"></label>
  <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
  <button class="primary">Sign in</button>
</form></body></html>
