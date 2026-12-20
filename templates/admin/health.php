<h1>Health</h1>
<table><tbody><?php foreach ($checks as [$ok, $label, $detail]): ?><tr><td><strong class="<?= $ok ? 'good' : 'bad' ?>"><?= $ok ? 'OK' : 'Problem' ?></strong></td><td><?= enw_e($label) ?></td><td><?= enw_e((string) $detail) ?></td></tr><?php endforeach; ?></tbody></table>
