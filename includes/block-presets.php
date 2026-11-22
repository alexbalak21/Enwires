<?php
// Block presets: the ready-made layouts that CUSTOM block types (created in
// /admin/blocks.php) are built from.
//
// Why presets and not free-form HTML: the site's CSS is compiled by Tailwind, and
// Tailwind only knows the classes that are written out in full in the templates
// (includes/blocks/preset-*.php). A preset template contains every variant its options
// can produce, so a client can create and tune blocks WITHOUT anyone rebuilding the CSS.
//
// A preset lists:
//   fields   every field it can show (same format as the registry in block-registry.php)
//   parts    groups of fields an editor can switch on/off for a block type
//   options  layout choices; each becomes a "select" field with the type's default
//
// To add a preset: define it here, write includes/blocks/preset-<name>.php with every
// class written in full, then run `npm run build:css`.

function enw_block_presets() {
    static $p = null;
    if ($p !== null) return $p;

    $bg = ['name' => 'bg', 'label' => 'Background', 'type' => 'select', 'options' => enw_bg_options(), 'default' => 'bg'];
    $button = [
        ['name' => 'button',      'label' => 'Button label', 'type' => 'text'],
        ['name' => 'button_link', 'label' => 'Button links to', 'type' => 'link', 'default' => 'contact.php'],
    ];
    $columnsOpt = ['name' => 'columns', 'label' => 'Columns', 'type' => 'select', 'default' => '3',
                   'options' => ['2' => '2 columns', '3' => '3 columns', '4' => '4 columns']];

    $p = [

        'section' => [
            'label' => 'Text section',
            'description' => 'A heading, text and an optional button. Simple and flexible.',
            'parts' => [
                'text'   => ['label' => 'Text', 'fields' => ['text'], 'required' => false],
                'button' => ['label' => 'Button', 'fields' => ['button', 'button_link'], 'required' => false],
            ],
            'fields' => array_merge([
                ['name' => 'heading', 'label' => 'Heading', 'type' => 'text'],
                ['name' => 'text', 'label' => 'Text (a blank line starts a new paragraph)', 'type' => 'textarea'],
            ], $button),
            'options' => [
                $bg,
                ['name' => 'align', 'label' => 'Alignment', 'type' => 'select', 'default' => 'left',
                 'options' => ['left' => 'Left', 'center' => 'Centered']],
                ['name' => 'width', 'label' => 'Text width', 'type' => 'select', 'default' => 'normal',
                 'options' => ['narrow' => 'Narrow', 'normal' => 'Full width']],
            ],
        ],

        'columns' => [
            'label' => 'Columns of cards',
            'description' => 'A heading and a grid of short cards (title and text), in 2 to 4 columns.',
            'parts' => [
                'text' => ['label' => 'Introduction text', 'fields' => ['text'], 'required' => false],
            ],
            'fields' => [
                ['name' => 'heading', 'label' => 'Heading', 'type' => 'text'],
                ['name' => 'text', 'label' => 'Introduction text', 'type' => 'textarea'],
                ['name' => 'items', 'label' => 'Cards', 'type' => 'repeater', 'item_label' => 'Card',
                 'item_fields' => [
                    ['name' => 'title', 'label' => 'Title', 'type' => 'text'],
                    ['name' => 'text',  'label' => 'Text',  'type' => 'textarea'],
                 ]],
            ],
            'options' => [
                $columnsOpt,
                ['name' => 'card_style', 'label' => 'Card style', 'type' => 'select', 'default' => 'bordered',
                 'options' => ['plain' => 'Line above', 'bordered' => 'Boxed']],
                $bg,
            ],
        ],

        'media-text' => [
            'label' => 'Photo + text',
            'description' => 'A photo next to a heading, text and an optional button.',
            'parts' => [
                'button' => ['label' => 'Button', 'fields' => ['button', 'button_link'], 'required' => false],
            ],
            'fields' => array_merge([
                ['name' => 'heading', 'label' => 'Heading', 'type' => 'text'],
                ['name' => 'text', 'label' => 'Text (a blank line starts a new paragraph)', 'type' => 'textarea'],
                ['name' => 'image', 'label' => 'Photo', 'type' => 'image'],
            ], $button),
            'options' => [
                ['name' => 'image_side', 'label' => 'Photo position', 'type' => 'select', 'default' => 'right',
                 'options' => ['left' => 'Left', 'right' => 'Right']],
                $bg,
            ],
        ],

        'gallery' => [
            'label' => 'Photo grid',
            'description' => 'A heading and a grid of photos, in 2 to 4 columns.',
            'parts' => [
                'text' => ['label' => 'Introduction text', 'fields' => ['text'], 'required' => false],
            ],
            'fields' => [
                ['name' => 'heading', 'label' => 'Heading', 'type' => 'text'],
                ['name' => 'text', 'label' => 'Introduction text', 'type' => 'textarea'],
                ['name' => 'images', 'label' => 'Photos', 'type' => 'gallery'],
            ],
            'options' => [$columnsOpt, $bg],
        ],
    ];
    return $p;
}
