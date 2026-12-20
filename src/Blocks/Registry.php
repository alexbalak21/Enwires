<?php
declare(strict_types=1);
namespace Enwires\Blocks;

/**
 * One definition per block type: the same schema drives the editor form, the server-side
 * validation, the defaults and the renderer (templates/blocks/<type>.php).
 *
 * Field types
 *   text, textarea   translated string
 *   select, link, checkbox   shared value (link = "page:<key>" | https://… | mailto:… | tel:…)
 *   image            shared {src}; translated {alt, caption}
 *   gallery          shared rows [{id, src}]; translated alt per row id
 *   repeater         shared rows [{id}];      translated sub-fields per row id
 */
final class Registry
{
    public const BG = ['bg' => 'Grey', 'charcoal' => 'Charcoal (dark)', 'paper' => 'Paper (light)'];

    public static function types(): array
    {
        static $t = null;
        if ($t !== null) return $t;
        $bg = fn(string $d) => ['name' => 'bg', 'label' => 'Background', 'type' => 'select', 'options' => self::BG, 'default' => $d];
        $text = fn(string $n, string $l, string $type = 'text') => ['name' => $n, 'label' => $l, 'type' => $type];

        return $t = [
            'hero' => ['label' => 'Hero (big headline)', 'summary' => 'headline', 'fields' => [
                $text('eyebrow', 'Eyebrow'), $text('headline', 'Headline'), $text('text', 'Text', 'textarea'),
                $text('cta_primary', 'Primary button label'),
                ['name' => 'cta_primary_link', 'label' => 'Primary button links to', 'type' => 'link', 'default' => 'page:product'],
                $text('cta_secondary', 'Secondary button label'),
                ['name' => 'cta_secondary_link', 'label' => 'Secondary button links to', 'type' => 'link', 'default' => 'page:contact'],
            ]],
            'page-intro' => ['label' => 'Page intro (title + text)', 'summary' => 'heading', 'fields' => [
                $text('eyebrow', 'Eyebrow'), $text('heading', 'Title'), $text('text', 'Text', 'textarea'),
                ['name' => 'wide_title', 'label' => 'Let the title use the full width', 'type' => 'checkbox', 'default' => false],
                ['name' => 'tight', 'label' => 'Less space below', 'type' => 'checkbox', 'default' => false],
            ]],
            'divider' => ['label' => 'Divider ribbon', 'summary' => '', 'fields' => []],
            'text-stat' => ['label' => 'Text + big number', 'summary' => 'heading', 'fields' => [
                ['name' => 'layout', 'label' => 'Layout', 'type' => 'select', 'default' => 'text-left', 'options' => ['text-left' => 'Text left, number right', 'stat-left' => 'Number left, text right']],
                $bg('bg'), $text('heading', 'Heading'), $text('p1', 'Paragraph 1', 'textarea'), $text('p2', 'Paragraph 2', 'textarea'),
                $text('stat_number', 'Big number'), $text('stat_label', 'Caption under the number'),
            ]],
            'card-list' => ['label' => 'List of cards (title + text)', 'summary' => 'heading', 'fields' => [
                $bg('bg'), $text('heading', 'Heading'),
                ['name' => 'items', 'label' => 'Items', 'type' => 'repeater', 'sub' => [$text('title', 'Title'), $text('text', 'Text', 'textarea')]],
            ]],
            'figure' => ['label' => 'Photo with caption', 'summary' => 'heading', 'fields' => [
                $bg('bg'), $text('heading', 'Heading'), $text('text', 'Text', 'textarea'),
                ['name' => 'image', 'label' => 'Photo', 'type' => 'image'],
            ]],
            'image-strip' => ['label' => 'Row of photos', 'summary' => 'heading', 'fields' => [
                $bg('bg'), $text('heading', 'Heading'), $text('text', 'Text', 'textarea'),
                ['name' => 'tight_bottom', 'label' => 'Remove the space below the photos', 'type' => 'checkbox', 'default' => false],
                ['name' => 'images', 'label' => 'Photos', 'type' => 'gallery'],
            ]],
            'steps' => ['label' => 'Steps + photos', 'summary' => 'heading', 'fields' => [
                $bg('bg'), $text('heading', 'Heading'),
                ['name' => 'steps', 'label' => 'Steps', 'type' => 'repeater', 'sub' => [$text('title', 'Title'), $text('text', 'Text', 'textarea')]],
                ['name' => 'images', 'label' => 'Photos', 'type' => 'gallery'],
            ]],
            'cta' => ['label' => 'Call to action', 'summary' => 'heading', 'fields' => [
                $bg('charcoal'), $text('heading', 'Heading'), $text('text', 'Text', 'textarea'), $text('button', 'Button label'),
                ['name' => 'button_link', 'label' => 'Button links to', 'type' => 'link', 'default' => 'page:contact'],
            ]],
            'contact-form' => ['label' => 'Contact form', 'summary' => '', 'fields' => [
                $bg('paper'),
                ['name' => 'show_info', 'label' => 'Show location and email beside the form', 'type' => 'checkbox', 'default' => true],
                $text('name_label', 'Name label'), $text('phone_label', 'Phone label'), $text('email_label', 'Email label'),
                $text('subject_label', 'Subject label'), $text('message_label', 'Message label'), $text('required_note', 'Required note'),
                $text('submit', 'Send button'), $text('success', 'Success message'),
                $text('error_name', 'Error: name'), $text('error_email', 'Error: email'), $text('error_message', 'Error: message'),
                $text('info_location_label', 'Location label'), $text('info_email_label', 'Email label (info)'),
            ]],
        ];
    }

    public static function has(string $type): bool { return isset(self::types()[$type]); }
    public static function get(string $type): ?array { return self::types()[$type] ?? null; }
    public static function field(string $type, string $name): ?array
    {
        foreach (self::types()[$type]['fields'] ?? [] as $f) if ($f['name'] === $name) return $f;
        return null;
    }
}
