<?php
declare(strict_types=1);
namespace Enwires\Html;

/**
 * Allowlist sanitizer for text fields (the "inline policy").
 * Allowed: strong em b i u br sup sub small, a[href], span[class from the approved text styles].
 * Everything else is unwrapped (its text is kept); script/style/iframe/etc. are removed with their content.
 */
final class Sanitizer
{
    private const TAGS = ['strong', 'em', 'b', 'i', 'u', 'br', 'sup', 'sub', 'small', 'a', 'span'];
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'svg', 'math', 'template', 'noscript', 'textarea', 'select', 'option', 'button', 'input', 'link', 'meta', 'title', 'head'];

    /** Text styles an editor may apply (same list as the legacy CMS). */
    public static function textStyles(): array
    {
        return [
            'subtitle' => ['Subtitle', 'text-xl font-semibold'],
            'lead'     => ['Lead text', 'text-lg'],
            'big'      => ['Big', 'text-3xl font-bold'],
            'small'    => ['Small', 'text-sm'],
            'accent'   => ['Accent colour', 'text-red font-semibold'],
            'label'    => ['Capitals label', 'text-sm font-semibold uppercase tracking-widest'],
        ];
    }

    private static function allowedClasses(): array
    {
        static $a = null;
        if ($a === null) { $a = []; foreach (self::textStyles() as [, $cls]) $a[$cls] = true; }
        return $a;
    }

    public static function inline(?string $html): string
    {
        $html = (string) $html;
        if ($html === '') return '';
        if (strpbrk($html, '<&') === false) return htmlspecialchars($html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $doc = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="enw-root">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('enw-root');
        if (!$root) return htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        self::clean($root);
        $out = '';
        foreach ($root->childNodes as $child) $out .= $doc->saveHTML($child);
        return $out;
    }

    private static function clean(\DOMNode $node): void
    {
        $children = [];
        foreach ($node->childNodes as $c) $children[] = $c;
        foreach ($children as $c) {
            if ($c instanceof \DOMComment || $c instanceof \DOMProcessingInstruction) { $node->removeChild($c); continue; }
            if (!($c instanceof \DOMElement)) continue;
            $name = strtolower($c->nodeName);
            if (in_array($name, self::DROP, true)) { $node->removeChild($c); continue; }
            self::clean($c);
            if (!in_array($name, self::TAGS, true)) {
                while ($c->firstChild) $node->insertBefore($c->firstChild, $c);
                $node->removeChild($c);
                continue;
            }
            self::cleanAttributes($c, $name);
            if ($name === 'span' && !$c->hasAttribute('class')) {            // a span without an approved class is meaningless
                while ($c->firstChild) $node->insertBefore($c->firstChild, $c);
                $node->removeChild($c);
            }
        }
    }

    private static function cleanAttributes(\DOMElement $el, string $name): void
    {
        $keep = [];
        foreach (iterator_to_array($el->attributes) as $attr) {
            $a = strtolower($attr->nodeName);
            $v = trim($attr->nodeValue ?? '');
            if ($name === 'a' && $a === 'href' && self::safeUrl($v)) $keep['href'] = $v;
            elseif ($name === 'a' && $a === 'target' && $v === '_blank') $keep['target'] = '_blank';
            elseif ($name === 'span' && $a === 'class') {
                $norm = trim((string) preg_replace('/\s+/', ' ', $v));
                if (isset(self::allowedClasses()[$norm])) $keep['class'] = $norm;
            }
        }
        foreach (iterator_to_array($el->attributes) as $attr) $el->removeAttribute($attr->nodeName);
        foreach ($keep as $k => $v) $el->setAttribute($k, $v);
        if (($keep['target'] ?? '') === '_blank') $el->setAttribute('rel', 'noopener noreferrer');
    }

    /** Relative paths, anchors, http(s), mailto and tel only. Control characters are stripped first (java\nscript:). */
    public static function safeUrl(string $url): bool
    {
        $u = preg_replace('/[\x00-\x20\x7f]+/', '', html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '';
        if ($u === '') return false;
        if (preg_match('#^(https?:|mailto:|tel:)#i', $u)) return true;
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $u)) return false;           // any other scheme
        return $u[0] === '/' && !str_starts_with($u, '//') || $u[0] === '#' || preg_match('#^[a-z0-9_-]#i', $u) === 1;
    }
}
