<?php
// Uploaded videos: files in assets/video/ (mp4 / webm), uploaded in the admin (admin/videos.php,
// admin/video-upload.php) and chosen in the "Video" block or a designed block's video element.
//
// A video is stored as a plain file name. The server never converts videos: compress them before
// uploading (see the command shown in admin/videos.php): ~5 Mbit/s is plenty for the web.

define('ENW_VIDEO_DIR', dirname(__DIR__) . '/assets/video');
define('ENW_VIDEO_MAX_MB', 300);   // largest upload accepted

/** A safe stored name, or '' */
function enw_clean_video_name($name) {
    $name = basename((string) $name);
    return preg_match('/^[a-z0-9][a-z0-9._-]{0,100}\.(mp4|webm)$/i', $name) === 1 ? $name : '';
}

function enw_video_type($name) {
    return strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'webm' ? 'video/webm' : 'video/mp4';
}

function enw_video_exists($name) {
    return $name !== '' && is_file(ENW_VIDEO_DIR . '/' . $name);
}

function enw_video_url($name) {
    return (defined('ASSETS_URL') ? ASSETS_URL : '/') . 'assets/video/' . rawurlencode($name);
}

/** [{name, size, mtime, type}], newest first. */
function enw_video_list() {
    $out = [];
    foreach (glob(ENW_VIDEO_DIR . '/*.{mp4,webm}', GLOB_BRACE) ?: [] as $f) {
        $n = basename($f);
        if (enw_clean_video_name($n) === '') continue;
        $out[] = ['name' => $n, 'size' => (int) filesize($f), 'mtime' => (int) filemtime($f), 'type' => enw_video_type($n)];
    }
    usort($out, fn($a, $b) => $b['mtime'] <=> $a['mtime']);
    return $out;
}

/**
 * The <video> markup shared by the Video block and the designer's video element.
 *   $video  ['src' => file name, 'label' => text for screen readers]
 *   $poster ['src' => image file name] (shown before play: required in practice, the file is not
 *           downloaded until the visitor presses play)
 *   $mode   'player' (controls) or 'loop' (silent, autoplays when visible, with a pause button)
 */
function enw_video_html(array $video, array $poster, $mode, $class = '') {
    $name = enw_clean_video_name($video['src'] ?? '');
    if ($name === '' || !enw_video_exists($name)) {
        return defined('ENW_DESIGN_PREVIEW') || defined('ENWIRES_PREVIEW')
            ? '<div style="padding:40px;text-align:center;color:#999;border:2px dashed #888;font:14px sans-serif">No video selected</div>'
            : '';
    }
    $loop = $mode === 'loop';
    $label = (string) ($video['label'] ?? '');
    $url = enw_video_url($name);
    $posterSrc = enw_clean_filename($poster['src'] ?? '');
    $attrs = ' preload="none" playsinline' . ($posterSrc !== '' ? ' poster="' . enw_img_src($posterSrc) . '"' : '')
           . ($label !== '' ? ' aria-label="' . enw_attr($label) . '"' : '');
    $attrs .= $loop ? ' muted loop data-enw-loop' : ' controls';
    $html = '<video' . ($class !== '' ? ' class="' . enw_attr($class) . '"' : '') . $attrs . '>'
          . '<source src="' . enw_attr($url) . '" type="' . enw_video_type($name) . '">'
          . '<a href="' . enw_attr($url) . '">' . enw_attr($label !== '' ? $label : $name) . '</a>'
          . '</video>';
    if ($loop) {   // WCAG 2.2.2: anything that moves by itself needs a pause control
        $html .= '<button type="button" class="enw-video-toggle absolute bottom-3 right-3 z-10 rounded-[2px] bg-charcoal/80 px-3 py-1.5 text-[.8rem] text-ink" data-enw-video-toggle aria-label="Pause video">❚❚</button>';
    }
    return $html;
}
