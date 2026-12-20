<h1>Users</h1><p class="hint">Create users on the server: <code>php bin/console user:create email name password [admin|editor]</code></p>
<table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Last sign-in (UTC)</th></tr></thead><tbody>
<?php foreach ($rows as $u): ?><tr><td><?= enw_e($u['name']) ?></td><td><?= enw_e($u['email']) ?></td><td><?= enw_e($u['role']) ?></td><td><?= enw_e((string) $u['last_login_at']) ?></td></tr><?php endforeach; ?></tbody></table>
