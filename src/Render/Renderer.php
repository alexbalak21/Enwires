<?php
declare(strict_types=1);
namespace Enwires\Render;

use Enwires\Config;
use Enwires\Content\Resolver;
use Enwires\Languages;
use Enwires\Service\Pages;
use Enwires\Settings;

/** The one renderer: used by the live preview, the static build and the PHP fallback. */
final class Renderer
{
    public const DEFAULT_TEXTS = [
        'tagline' => '', 'toggle_aria' => 'Menu', 'logo_alt' => 'Logo', 'badge_alt' => '', 'copyright' => '© ENWIRES — {year}',
        'nav' => [], 'lang_label' => 'Language',
    ];

    /**
     * @param array $opts preview(bool), contact(array|null state of the contact form), year(int)
     */
    public static function page(string $key, string $lang, array $doc, array $opts = []): string
    {
        $page = Pages::get($key) ?? throw new \RuntimeException("Unknown page $key");
        $site = Settings::site();
        $texts = Settings::mergeTexts(self::DEFAULT_TEXTS, Settings::i18n('texts', $lang));
        $meta = Resolver::meta($doc, $lang);
        $title = $meta['title'] !== '' ? $meta['title'] : ($key === 'notfound' ? '404' : $page['label']);
        $brand = $site['name'] . ($texts['tagline'] !== '' ? ' — ' . $texts['tagline'] : '');
        $noindex = (bool) $page['noindex'] || $page['status'] !== 'published' || !empty($opts['preview']) || $key === 'notfound';

        $alternates = [];
        if ($page['has_url']) foreach (Languages::enabled() as $code => $l) $alternates[$l['html_lang']] = Urls::absolute(Urls::path($key, $code));
        $path = $page['has_url'] ? Urls::path($key, $lang) : Urls::home($lang);

        $ogImage = $site['default_image'];
        foreach ($doc['blocks'] ?? [] as $b) if (($b['type'] ?? '') === 'figure' && !empty($b['props']['image']['src'])) { $ogImage = $b['props']['image']['src']; break; }

        $ctx = [
            'lang' => $lang, 'langMeta' => Languages::all()[$lang], 'languages' => Languages::enabled(), 'site' => $site, 'texts' => $texts,
            'pageKey' => $key, 'page' => $page, 'meta' => $meta, 'title' => $title . ' · ' . $brand, 'brand' => $brand,
            'description' => $meta['description'] !== '' ? $meta['description'] : $site['default_description'],
            'keywords' => $meta['keywords'] !== '' ? $meta['keywords'] : $site['default_keywords'],
            'noindex' => $noindex, 'path' => $path, 'canonical' => Urls::absolute($path), 'alternates' => $alternates,
            'xdefault' => Urls::absolute($page['has_url'] ? Urls::path($key, 'en') : '/'),
            'ogImage' => Urls::absolute('/assets/img/' . $ogImage), 'year' => $opts['year'] ?? (int) gmdate('Y'),
            'preview' => !empty($opts['preview']), 'contact' => $opts['contact'] ?? null,
        ];
        View::$ctx = $ctx;
        try {
            $body = '';
            foreach ($doc['blocks'] ?? [] as $b) $body .= self::block($b, $lang);
            return View::render('site/layout', $ctx + ['body' => $body]);
        } finally { View::$ctx = []; }
    }

    public static function block(array $b, string $lang): string
    {
        $type = (string) ($b['type'] ?? '');
        if (!\Enwires\Blocks\Registry::has($type)) return '';
        return View::render('blocks/' . $type, ['b' => $b, 'f' => Resolver::fields($b, $lang)]);
    }

    /** Render one block for the editor's preview without the page shell. */
    public static function blockOnly(array $b, string $lang): string { return self::block($b, $lang); }
}
