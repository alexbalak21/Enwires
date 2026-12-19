<?php
// Video library: upload videos to the server, see where they are used, delete unused ones.
// Uploads are chunked (admin/video-upload.php), so they work under small PHP limits.
require_once __DIR__ . '/includes/auth.php';
admin_require_login();
require_once __DIR__ . '/includes/blocks-store.php';

function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function fmt($b) { return $b >= 1073741824 ? round($b / 1073741824, 1) . ' GB' : ($b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, round($b / 1024)) . ' KB'); }

/** name => [page labels] for every video file referenced by a block. */
function vd_usage(array $names) {
    $use = [];
    $pages = enw_pages_all();
    foreach (enw_structure_load() as $pk => $blocks) {
        if (!is_array($blocks)) continue;
        enw_walk_structure($blocks, function ($sb) use (&$use, $names, $pk, $pages) {
            if (!isset($sb['shared']) || !is_array($sb['shared'])) return;
            array_walk_recursive($sb['shared'], function ($v) use (&$use, $names, $pk, $pages) {
                if (is_string($v) && isset($names[$v])) $use[$v][$pk] = $pages[$pk]['label'] ?? $pk;
            });
        });
    }
    return $use;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_verify_csrf()) {
        $_SESSION['vd_flash'] = ['error', 'Your session expired — please try again.'];
    } elseif (($_POST['action'] ?? '') === 'delete') {
        $name = enw_clean_video_name($_POST['name'] ?? '');
        $use = $name !== '' ? (vd_usage([$name => true])[$name] ?? []) : [];
        if ($name === '' || !enw_video_exists($name)) {
            $_SESSION['vd_flash'] = ['error', 'Unknown video.'];
        } elseif ($use) {
            $_SESSION['vd_flash'] = ['error', 'This video is still used on: ' . implode(', ', array_values($use)) . '. Remove it from those blocks first.'];
        } else {
            @unlink(ENW_VIDEO_DIR . '/' . $name);
            @unlink(ENW_VIDEO_DIR . '/' . pathinfo($name, PATHINFO_FILENAME) . '.jpg');   // its poster
            $_SESSION['vd_flash'] = ['success', 'Video deleted.'];
        }
    }
    header('Location: videos.php');
    exit;
}
$flash = $_SESSION['vd_flash'] ?? null;
unset($_SESSION['vd_flash']);

$videos = enw_video_list();
$names = [];
foreach ($videos as $v) $names[$v['name']] = true;
$usage = vd_usage($names);
$total = array_sum(array_column($videos, 'size'));
$free = @disk_free_space(dirname(__DIR__));
$phpUp = ini_get('upload_max_filesize');
$phpPost = ini_get('post_max_size');
$writable = is_dir(ENW_VIDEO_DIR) ? is_writable(ENW_VIDEO_DIR) : is_writable(dirname(ENW_VIDEO_DIR));

$pageTitle = 'Videos';
require __DIR__ . '/includes/layout-header.php';
?>
<a href="pages.php" class="back-link">&larr; Back to pages</a>
<h1>Videos</h1>
<p class="subtitle">Upload videos here, then pick them in a <strong>Video</strong> block. <?php echo count($videos); ?> video<?php echo count($videos) === 1 ? '' : 's'; ?>, <?php echo h(fmt($total)); ?> in total.</p>

<?php if ($flash): ?><div class="alert alert-<?php echo h($flash[0]); ?>"><?php echo h($flash[1]); ?></div><?php endif; ?>
<?php if (!$writable): ?><div class="alert alert-error">The folder <code>assets/video/</code> is not writable by the web server: uploads will fail.</div><?php endif; ?>

<div class="panel">
  <h2>Upload a video</h2>
  <p>
    <input type="file" id="vd-file" accept="video/mp4,video/webm,.mp4,.webm">
    <button type="button" class="btn-primary" id="vd-go">Upload</button>
  </p>
  <div class="vd-progress" id="vd-progress" hidden><div class="vd-bar"><span id="vd-bar"></span></div><span id="vd-pct" class="field-hint"></span></div>
  <p id="vd-msg" class="field-hint" role="status"></p>
  <p class="field-hint">
    MP4 (H.264) or WebM, <?php echo (int) ENW_VIDEO_MAX_MB; ?> MB at most. The server does not convert videos: compress yours first. A 2-minute video should be well under 100 MB; a short silent loop only a few MB. With <a href="https://ffmpeg.org" target="_blank" rel="noopener">ffmpeg</a>:
  </p>
  <pre class="vd-cmd">ffmpeg -i input.mov -vf scale=-2:1080 -c:v libx264 -crf 28 -preset slow -c:a aac -b:a 96k -movflags +faststart output.mp4</pre>
  <p class="field-hint">Server limits (the upload is cut into pieces, so these only decide the piece size): upload_max_filesize <?php echo h($phpUp); ?>, post_max_size <?php echo h($phpPost); ?><?php echo $free !== false ? ', free disk ' . h(fmt((int) $free)) : ''; ?>.</p>
</div>

<div class="panel">
  <h2>Library</h2>
  <?php if (!$videos): ?><p class="field-hint">No video yet.</p><?php else: ?>
  <table class="users-table">
    <thead><tr><th>Video</th><th>Size</th><th>Used on</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($videos as $v): $u = $usage[$v['name']] ?? []; ?>
      <tr>
        <td><details><summary><code><?php echo h($v['name']); ?></code></summary>
          <video src="<?php echo h(enw_video_url($v['name'])); ?>" controls preload="none" style="max-width:360px;margin-top:8px;display:block"></video></details></td>
        <td><?php echo h(fmt($v['size'])); ?></td>
        <td><?php echo $u ? h(implode(', ', array_values($u))) : '<span class="field-hint">unused</span>'; ?></td>
        <td class="users-table-actions">
          <form method="post" style="display:inline;" onsubmit="return confirm('Delete this video file?');">
            <?php echo admin_csrf_field(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="name" value="<?php echo h($v['name']); ?>">
            <button type="submit" class="link-button"<?php echo $u ? ' disabled title="Still in use"' : ''; ?>>Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<script src="assets/video-upload.js?v=<?php echo (int) @filemtime(__DIR__ . '/assets/video-upload.js'); ?>"></script>
<script>
(function () {
  var csrf = <?php echo json_encode(admin_csrf_token()); ?>;
  var file = document.getElementById('vd-file'), go = document.getElementById('vd-go');
  var prog = document.getElementById('vd-progress'), bar = document.getElementById('vd-bar'), pct = document.getElementById('vd-pct'), msg = document.getElementById('vd-msg');
  go.addEventListener('click', function () {
    var f = file.files[0];
    if (!f) { msg.textContent = 'Choose a video file first.'; return; }
    go.disabled = true; file.disabled = true; prog.hidden = false; bar.style.width = '0'; msg.textContent = 'Uploading ' + f.name + ' (' + EnwVideoUpload.format(f.size) + ')…';
    EnwVideoUpload.upload(f, csrf, function (p) { bar.style.width = Math.round(p * 100) + '%'; pct.textContent = Math.round(p * 100) + '%'; })
      .then(function () { msg.textContent = 'Done.'; location.reload(); })
      .catch(function (e) { go.disabled = false; file.disabled = false; prog.hidden = true; msg.textContent = '✗ ' + e.message; });
  });
})();
</script>
<?php require __DIR__ . '/includes/layout-footer.php'; ?>
