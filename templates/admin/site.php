<h1>Site settings</h1>
<form method="post" class="panel"><input type="hidden" name="_csrf" value="<?= enw_e($csrf) ?>">
<label>Location (footer and contact page)<input name="location" value="<?= enw_e($site['location']) ?>"></label>
<label>Public email<input type="email" name="email" value="<?= enw_e($site['email']) ?>"></label>
<label>Contact form messages are emailed to<input type="email" name="contact_recipient" value="<?= enw_e($site['contact_recipient']) ?>"></label>
<label class="check"><input type="checkbox" name="show_lang_switch" value="1" <?= $site['show_lang_switch'] ? 'checked' : '' ?>> Show the language switcher</label>
<fieldset><legend>Pages in the header and footer menus</legend><?php foreach ($pages as $k => $p): if (!$p['has_url'] || $p['status'] === 'archived') continue; ?>
<label class="check"><input type="checkbox" name="nav[]" value="<?= enw_e($k) ?>" <?= in_array($k, $site['nav'], true) ? 'checked' : '' ?>> Header: <?= enw_e($p['label']) ?></label>
<label class="check"><input type="checkbox" name="footer_nav[]" value="<?= enw_e($k) ?>" <?= in_array($k, $site['footer_nav'], true) ? 'checked' : '' ?>> Footer: <?= enw_e($p['label']) ?></label><?php endforeach; ?></fieldset>
<?php foreach ($languages as $c => $l): $t = $texts[$c] ?? []; ?><fieldset><legend>Texts — <?= enw_e($l['name']) ?></legend>
<label>Tagline<input name="texts[<?= enw_e($c) ?>][tagline]" value="<?= enw_e($t['tagline'] ?? '') ?>"></label>
<label>Menu button label (accessibility)<input name="texts[<?= enw_e($c) ?>][toggle_aria]" value="<?= enw_e($t['toggle_aria'] ?? '') ?>"></label>
<label>Logo description<input name="texts[<?= enw_e($c) ?>][logo_alt]" value="<?= enw_e($t['logo_alt'] ?? '') ?>"></label>
<label>Certification badge description<input name="texts[<?= enw_e($c) ?>][badge_alt]" value="<?= enw_e($t['badge_alt'] ?? '') ?>"></label>
<label>Copyright line (use {year})<input name="texts[<?= enw_e($c) ?>][copyright]" value="<?= enw_e($t['copyright'] ?? '') ?>"></label>
<?php foreach ($pages as $k => $p): if (!$p['has_url'] || $p['status'] === 'archived') continue; ?><label>Menu label: <?= enw_e($p['label']) ?><input name="texts[<?= enw_e($c) ?>][nav][<?= enw_e($k) ?>]" value="<?= enw_e($t['nav'][$k] ?? '') ?>"></label><?php endforeach; ?></fieldset><?php endforeach; ?>
<button class="primary">Save and rebuild</button></form>
