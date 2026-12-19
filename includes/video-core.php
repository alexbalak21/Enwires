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

/** The poster captured when a video was uploaded (assets/video/<name>.jpg), or ''. */
function enw_video_auto_poster($name) {
    $base = pathinfo($name, PATHINFO_FILENAME);
    return is_file(ENW_VIDEO_DIR . '/' . $base . '.jpg') ? (defined('ASSETS_URL') ? ASSETS_URL : '/') . 'assets/video/' . rawurlencode($base) . '.jpg' : '';
}

/**
 * A YouTube or Vimeo address => ['src' => privacy-friendly embed address, 'provider' => ...] or null.
 * Only these two providers are accepted, and only the video id is kept.
 */
function enw_video_embed_info($url) {
    $url = trim((string) $url);
    if ($url === '' || strlen($url) > 300) return null;
    if (preg_match('~^https?://(?:www\.|m\.)?youtube\.com/(?:watch\?(?:[^\s#]*&)?v=|embed/|shorts/|live/)([A-Za-z0-9_-]{11})~', $url, $m)
        || preg_match('~^https?://youtu\.be/([A-Za-z0-9_-]{11})~', $url, $m)) {
        return ['provider' => 'youtube', 'src' => 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?autoplay=1&rel=0'];
    }
    if (preg_match('~^https?://(?:www\.)?vimeo\.com/(?:video/)?([0-9]{6,12})~', $url, $m) || preg_match('~^https?://player\.vimeo\.com/video/([0-9]{6,12})~', $url, $m)) {
        return ['provider' => 'vimeo', 'src' => 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=1&dnt=1'];
    }
    return null;
}

/**
 * YouTube / Vimeo without loading anything third-party until the visitor clicks: a poster and a play button;
 * assets/js/main.js swaps the button for the player.
 */
function enw_video_embed_html($url, array $poster, $label = '') {
    $info = enw_video_embed_info($url);
    if ($info === null) return '';
    $posterSrc = enw_clean_filename($poster['src'] ?? '');
    $img = $posterSrc !== '' ? '<img src="' . enw_img_src($posterSrc) . '" alt="" class="absolute inset-0 h-full w-full object-cover" loading="lazy">' : '';
    return '<button type="button" class="absolute inset-0 z-10 grid place-items-center bg-black" data-enw-embed="' . enw_attr($info['src']) . '" data-enw-embed-title="' . enw_attr($label) . '" aria-label="' . enw_attr('Play video' . ($label !== '' ? ': ' . $label : '')) . '">'
         . $img . '<span class="relative grid h-16 w-16 place-items-center rounded-full bg-red text-2xl text-white">▶</span>'
         . '<span class="relative mt-3 text-[.75rem] text-ink-dim">' . enw_attr($info['provider'] === 'youtube' ? 'YouTube loads when you press play' : 'Vimeo loads when you press play') . '</span></button>';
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
    $posterUrl = $posterSrc !== '' ? enw_img_src($posterSrc) : enw_video_auto_poster($name);   // the editor's poster, else the one captured at upload
    $attrs = ' preload="none" playsinline' . ($posterUrl !== '' ? ' poster="' . enw_attr($posterUrl) . '"' : '')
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
