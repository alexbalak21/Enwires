<?php
declare(strict_types=1);
// Template helpers (global, prefixed enw_). Templates are plain PHP; everything printed goes through these.
use Enwires\Html\Sanitizer;
use Enwires\Render\Urls;
use Enwires\Render\View;

function enw_e(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
/** Rich text field: sanitized on output (it was also sanitized when saved). */
function enw_rich(?string $s): string { return Sanitizer::inline($s); }
function enw_img(string $file): string { return enw_e('/assets/img/' . ltrim($file, '/')); }
function enw_band(string $v): string { return ['bg' => 'band-bg', 'charcoal' => 'band-charcoal', 'paper' => 'band-paper'][$v] ?? 'band-bg'; }
function enw_href(string $link): string { return enw_e(Urls::href($link, (string) View::ctx('lang', 'en'))); }
function enw_block_attrs(array $b): string { return View::ctx('preview') ? ' data-enw-block="' . enw_e((string) ($b['id'] ?? '')) . '"' : ''; }
function enw_asset(string $path): string
{
    $file = dirname(__DIR__, 2) . '/public/assets/' . ltrim($path, '/');
    return '/assets/' . ltrim($path, '/') . (is_file($file) ? '?v=' . substr(md5_file($file), 0, 10) : '');
}
