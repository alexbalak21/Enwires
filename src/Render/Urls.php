<?php
declare(strict_types=1);
namespace Enwires\Render;

use Enwires\Config;
use Enwires\Languages;
use Enwires\Service\Pages;

final class Urls
{
    /** Root-relative URL of a page in a language: "/", "/product", "/fr/", "/fr/produit". */
    public static function path(string $key, string $lang): string
    {
        $p = Pages::get($key);
        $slug = $p ? Pages::slug($p, $lang) : '';
        return '/' . Languages::prefix($lang) . ($slug ?? '');
    }
    public static function home(string $lang): string { return '/' . Languages::prefix($lang); }
    public static function absolute(string $path): string { return Config::get('site_url') . $path; }

    /** "page:<key>" | other URL  =>  href in the given language. A link to a missing page falls back to the home page. */
    public static function href(string $link, string $lang): string
    {
        if (str_starts_with($link, 'page:')) {
            $k = substr($link, 5);
            $p = Pages::get($k);
            return ($p && $p['has_url'] && $p['status'] !== 'archived') ? self::path($k, $lang) : self::home($lang);
        }
        return $link;
    }
    /** Path of the compiled file, relative to public/_site/, for a page in a language. */
    public static function file(string $key, string $lang): string
    {
        $p = Pages::get($key);
        $slug = $p ? (Pages::slug($p, $lang) ?? '') : '';
        $prefix = Languages::prefix($lang);
        return $slug === '' ? $prefix . 'index.html' : $prefix . $slug . '.html';
    }
}
