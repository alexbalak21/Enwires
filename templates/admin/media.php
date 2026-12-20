<h1>Images</h1>
<form method="post" enctype="multipart/form-data" class="panel row"><input type="hidden" name="_csrf" value="<?= enw_e($csrf) ?>">
<label>Upload (JPEG, PNG or WebP, up to 10 MB)<input type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label><button class="primary">Upload</button></form>
<ul class="grid"><?php foreach ($images as $f): ?><li><img src="/assets/img/<?= enw_e($f) ?>" alt="" loading="lazy"><code><?= enw_e($f) ?></code></li><?php endforeach; ?></ul>
