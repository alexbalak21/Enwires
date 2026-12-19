<?php
// Block registry — the single source of truth for the block builder.
//
// Each block type lists its fields. A field's type decides what is SHARED
// by all languages and what is TRANSLATED per language:
//
//   text / textarea  translated   (string)
//   select / link    shared       (one of the allowed options)
//   checkbox         shared       (true / false)
//   image            src shared;  alt (and optional caption) translated
//   gallery          list of images. Order + src shared; alt translated
//   repeater         list of rows.   Order shared; the sub-fields translated
//
// To add a new block type: add an entry here, then create
// includes/blocks/<type>.php that renders it. The admin builder picks it up
// automatically.

require_once __DIR__ . '/pages-core.php';
require_once __DIR__ . '/block-types-core.php';

/**
 * Every page of the site (from the page registry, content/pages.json), except archived ones.
 * 'slug' is the English clean URL ('' = home); null means the page has no URL of its own
 * (the 404 page). 'file' is the PHP template that renders it ('page.php' for pages made in
 * the admin). Per-language slugs: enw_page_slug_for().
 */
function enw_site_pages() {
    $out = [];
    foreach (enw_pages_all() as $key => $p) {
        if ($p['status'] === 'archived') continue;
        $out[$key] = [
            'file'   => enw_page_template_file($key),
            'slug'   => $p['url'] ? ($p['slugs']['en'] ?? '') : null,
            'label'  => $p['label'],
            'status' => $p['status'],
        ];
    }
    return $out;
}

/** Pages built with blocks (key => label shown in the admin). */
function enw_block_pages() {
    $out = [];
    foreach (enw_pages_all() as $key => $p) {
        if ($p['status'] === 'archived') continue;
        $out[$key] = $p['admin_label'] . ($p['status'] === 'draft' ? ' (draft)' : '');
    }
    return $out;
}

/** Section background choices (value => label). Maps to .band-* CSS classes. */
function enw_bg_options() {
    return [
        'bg'       => 'Grey',
        'charcoal' => 'Charcoal (dark)',
        'paper'    => 'Paper (light)',
    ];
}

/**
 * Internal pages a button can link to (value => label).
 * The three original pages keep their old values ('product.php') so saved content
 * still works; every other page is 'page:<key>'.
 */
function enw_link_options() {
    $out = [];
    foreach (enw_pages_all() as $key => $p) {
        if (!$p['url'] || $p['status'] === 'archived') continue;
        $value = $p['template'] === 'blocks' ? 'page:' . $key : $p['template'];
        $out[$value] = $p['label'] . ($p['status'] === 'draft' ? ' (draft)' : '');
    }
    return $out;
}

function enw_block_types() {
    static $types = null;
    if ($types !== null) {
        return $types;
    }

    $bg = fn($default) => [
        'name' => 'bg', 'label' => 'Background', 'type' => 'select',
        'options' => enw_bg_options(), 'default' => $default,
    ];

    $types = [

        'hero' => [
            'label' => 'Hero (big headline)',
            'description' => 'Large opening section with two buttons.',
            'summary' => 'headline',
            'fields' => [
                ['name' => 'eyebrow',  'label' => 'Eyebrow (small line above headline)', 'type' => 'text'],
                ['name' => 'headline', 'label' => 'Headline', 'type' => 'text'],
                ['name' => 'text',     'label' => 'Text', 'type' => 'textarea'],
                ['name' => 'cta_primary',      'label' => 'Primary button label', 'type' => 'text'],
                ['name' => 'cta_primary_link', 'label' => 'Primary button links to', 'type' => 'link', 'default' => 'product.php'],
                ['name' => 'cta_secondary',      'label' => 'Secondary button label', 'type' => 'text'],
                ['name' => 'cta_secondary_link', 'label' => 'Secondary button links to', 'type' => 'link', 'default' => 'contact.php'],
                // Background. "default" keeps what the stylesheet draws (the microscope photo under a dark gradient).
                ['name' => 'bg_style', 'label' => 'Background', 'type' => 'select', 'default' => 'default',
                 'options' => ['default' => 'Default photo (from the stylesheet)', 'image' => 'My own photo', 'color' => 'A solid color']],
                ['name' => 'bg_image', 'label' => 'Background photo', 'type' => 'image', 'alt' => false,
                 'show_if' => ['bg_style' => ['image']]],
                ['name' => 'bg_color', 'label' => 'Background color', 'type' => 'color', 'default' => '#2b2b2c',
                 'show_if' => ['bg_style' => ['color']]],
                ['name' => 'bg_overlay', 'label' => 'Darkening over the photo', 'type' => 'select', 'default' => 'normal',
                 'options' => ['none' => 'None', 'soft' => 'Soft', 'normal' => 'Normal (as today)', 'strong' => 'Strong'],
                 'show_if' => ['bg_style' => ['default', 'image']]],
                ['name' => 'bg_tone', 'label' => 'Text color', 'type' => 'select', 'default' => 'light',
                 'options' => ['light' => 'Light text (for dark backgrounds)', 'dark' => 'Dark text (for light backgrounds)']],
            ],
        ],

        'page-intro' => [
            'label' => 'Page intro (title + text)',
            'description' => 'Compact page title for inner pages.',
            'summary' => 'heading',
            'fields' => [
                ['name' => 'eyebrow', 'label' => 'Eyebrow', 'type' => 'text'],
                ['name' => 'heading', 'label' => 'Title', 'type' => 'text'],
                ['name' => 'text',    'label' => 'Text', 'type' => 'textarea'],
                ['name' => 'wide_title', 'label' => 'Let the title use the full width', 'type' => 'checkbox', 'default' => false],
                ['name' => 'tight',      'label' => 'Less space below', 'type' => 'checkbox', 'default' => false],
            ],
        ],

        'divider' => [
            'label' => 'Ribbon divider',
            'description' => 'The decorative line between sections.',
            'summary' => null,
            'fields' => [],
        ],

        'text-stat' => [
            'label' => 'Text + big number',
            'description' => 'Two paragraphs next to a highlighted statistic.',
            'summary' => 'heading',
            'fields' => [
                ['name' => 'heading', 'label' => 'Heading', 'type' => 'text'],
                ['name' => 'p1', 'label' => 'Paragraph 1', 'type' => 'textarea'],
                ['name' => 'p2', 'label' => 'Paragraph 2', 'type' => 'textarea'],
                ['name' => 'stat_number', 'label' => 'Big number (e.g. 1.1&ndash;4&times;)', 'type' => 'text'],
                ['name' => 'stat_label',  'label' => 'Big number caption', 'type' => 'text'],
                [
                    'name' => 'layout', 'label' => 'Layout', 'type' => 'select', 'default' => 'text-left',
                    'options' => ['text-left' => 'Text left, number right', 'stat-left' => 'Number left, text right'],
                ],
                $bg('bg'),
            ],
        ],

        'card-list' => [
            'label' => 'Cards (title + text)',
            'description' => 'A heading with a list of short titled cards.',
            'summary' => 'heading',
            'fields' => [
                ['name' => 'heading', 'label' => 'Heading', 'type' => 'text'],
                [
                    'name' => 'items', 'label' => 'Cards', 'type' => 'repeater', 'item_label' => 'Card',
                    'item_fields' => [
                        ['name' => 'title', 'label' => 'Title', 'type' => 'text'],
                        ['name' => 'text',  'label' => 'Text',  'type' => 'textarea'],
                    ],
                ],
                $bg('charcoal'),
            ],
        ],

        'image-strip' => [
            'label' => 'Image strip',
            'description' => 'Heading, short text and a row of photos.',
            'summary' => 'heading',
            'fields' => [
                ['name' => 'heading', 'label' => 'Heading', 'type' => 'text'],
                ['name' => 'text',    'label' => 'Text', 'type' => 'textarea'],
                ['name' => 'images',  'label' => 'Photos', 'type' => 'gallery'],
                $bg('bg'),
                ['name' => 'tight_bottom', 'label' => 'Remove the space below the photos', 'type' => 'checkbox', 'default' => false],
            ],
        ],

        'figure' => [
            'label' => 'Photo with caption',
            'description' => 'Heading, text and one large captioned photo.',
            'summary' => 'heading',
            'fields' => [
                ['name' => 'heading', 'label' => 'Heading', 'type' => 'text'],
                ['name' => 'text',    'label' => 'Text', 'type' => 'textarea'],
                ['name' => 'image',   'label' => 'Photo', 'type' => 'image', 'caption' => true],
                $bg('bg'),
            ],
        ],

        'steps' => [
            'label' => 'Steps + photos',
            'description' => 'A numbered list of steps beside supporting photos.',
            'summary' => 'heading',
            'fields' => [
                ['name' => 'heading', 'label' => 'Heading', 'type' => 'text'],
                [
                    'name' => 'steps', 'label' => 'Steps', 'type' => 'repeater', 'item_label' => 'Step',
                    'item_fields' => [
                        ['name' => 'title', 'label' => 'Title', 'type' => 'text'],
                        ['name' => 'text',  'label' => 'Text',  'type' => 'textarea'],
                    ],
                ],
                ['name' => 'images', 'label' => 'Supporting photos', 'type' => 'gallery'],
                $bg('charcoal'),
            ],
        ],

        'contact-form' => [
            'label' => 'Contact form + details',
            'description' => 'The contact form (name, email, message) with the location and email beside it.',
            'summary' => 'submit',
            'fields' => [
                ['name' => 'name_label',    'label' => 'Label: name', 'type' => 'text'],
                ['name' => 'phone_label',   'label' => 'Label: phone', 'type' => 'text'],
                ['name' => 'email_label',   'label' => 'Label: email', 'type' => 'text'],
                ['name' => 'subject_label', 'label' => 'Label: subject', 'type' => 'text'],
                ['name' => 'message_label', 'label' => 'Label: message', 'type' => 'text'],
                ['name' => 'required_note', 'label' => 'Note about required fields', 'type' => 'text'],
                ['name' => 'submit',        'label' => 'Send button', 'type' => 'text'],
                ['name' => 'error_name',    'label' => 'Error: name missing', 'type' => 'text'],
                ['name' => 'error_email',   'label' => 'Error: email not valid', 'type' => 'text'],
                ['name' => 'error_message', 'label' => 'Error: message missing', 'type' => 'text'],
                ['name' => 'error_send',    'label' => 'Error: sending failed ({email} = your address)', 'type' => 'textarea'],
                ['name' => 'success',       'label' => 'Success message', 'type' => 'textarea'],
                ['name' => 'show_info', 'label' => 'Show the location and email beside the form', 'type' => 'checkbox', 'default' => true],
                ['name' => 'info_location_label', 'label' => 'Label: location', 'type' => 'text', 'show_if' => ['show_info' => [true]]],
                ['name' => 'info_email_label',    'label' => 'Label: email (details)', 'type' => 'text', 'show_if' => ['show_info' => [true]]],
                $bg('paper'),
            ],
        ],

        'cta' => [
            'label' => 'Call to action',
            'description' => 'Closing heading, text and a button.',
            'summary' => 'heading',
            'fields' => [
                ['name' => 'heading', 'label' => 'Heading', 'type' => 'text'],
                ['name' => 'text',    'label' => 'Text', 'type' => 'textarea'],
                ['name' => 'button',      'label' => 'Button label', 'type' => 'text'],
                ['name' => 'button_link', 'label' => 'Button links to', 'type' => 'link', 'default' => 'contact.php'],
                $bg('charcoal'),
            ],
        ],

    ];

    // Custom types made in /admin/blocks.php (a preset + choices). A built-in key always wins.
    foreach (enw_block_types_custom() as $key => $t) {
        if (!isset($types[$key])) {
            $types[$key] = enw_block_type_build($t);
        }
    }

    $types['html'] = [
        'label'       => 'HTML',
        'description' => 'Your own HTML: headings, lists, tables, images, links, styled text. Translated per language.',
        'summary'     => null,
        'fields'      => [
            ['name' => 'html', 'label' => 'HTML', 'type' => 'html'],
            ['name' => 'width', 'label' => 'Width', 'type' => 'select', 'default' => 'normal',
             'options' => ['narrow' => 'Narrow (reading width)', 'normal' => 'Page width', 'full' => 'Full width (no side margins)']],
            ['name' => 'bg', 'label' => 'Background', 'type' => 'select', 'options' => enw_bg_options(), 'default' => 'bg'],
        ],
    ];

    $types['video'] = [
        'label'       => 'Video',
        'description' => 'A heading and text with a video: a player with controls, or a silent looping background.',
        'summary'     => 'heading',
        'fields'      => [
            ['name' => 'heading', 'label' => 'Heading', 'type' => 'text'],
            ['name' => 'text', 'label' => 'Text', 'type' => 'textarea'],
            ['name' => 'video', 'label' => 'Video file', 'type' => 'video'],
            ['name' => 'poster', 'label' => 'Poster image (optional: the picture captured at upload is used otherwise)', 'type' => 'image', 'alt' => false],
            ['name' => 'embed', 'label' => 'or a YouTube / Vimeo address (used only when no video file is chosen)', 'type' => 'text', 'plain' => true],
            ['name' => 'mode', 'label' => 'Playback', 'type' => 'select', 'default' => 'player',
             'options' => ['player' => 'Player with controls', 'loop' => 'Silent loop (starts by itself, with a pause button)']],
            ['name' => 'ratio', 'label' => 'Shape', 'type' => 'select', 'default' => 'wide',
             'options' => ['wide' => 'Wide (16:9)', 'cinema' => 'Cinema (21:9)', 'classic' => 'Classic (4:3)', 'square' => 'Square']],
            ['name' => 'width', 'label' => 'Width', 'type' => 'select', 'default' => 'full',
             'options' => ['full' => 'Full width of the page', 'narrow' => 'Narrow']],
            ['name' => 'bg', 'label' => 'Background', 'type' => 'select', 'options' => enw_bg_options(), 'default' => 'charcoal'],
        ],
    ];

    // The block designer's live preview renders an UNSAVED design as the type "__draft".
    if (!empty($GLOBALS['__enw_draft_design']) && is_array($GLOBALS['__enw_draft_design'])) {
        $types['__draft'] = enw_block_type_build([
            'label' => 'Draft', 'description' => '', 'preset' => 'design', 'design' => $GLOBALS['__enw_draft_design'],
        ]);
    }

    // "Reusable block": shows a block kept in the shared library (the hidden "library" page).
    // Edit that block once and every page that shows it follows.
    $lib = [];
    $struct = enw_structure_load();
    $en = function_exists('enw_lang_content') ? enw_lang_content('en') : [];
    foreach (($struct['library'] ?? []) as $sb) {
        if (!is_array($sb) || !enw_valid_id($sb['id'] ?? null) || !isset($types[$sb['type'] ?? '']) || ($sb['type'] ?? '') === 'ref') continue;
        $name = '';
        foreach (['heading', 'headline', 'title'] as $k) {
            if (isset($en['blocks'][$sb['id']][$k]) && is_string($en['blocks'][$sb['id']][$k])) {
                $name = trim(strip_tags($en['blocks'][$sb['id']][$k]));
                break;
            }
        }
        $lib[$sb['id']] = $types[$sb['type']]['label'] . ($name !== '' ? ': ' . mb_substr($name, 0, 40) : '');
    }
    $types['ref'] = [
        'label'       => 'Reusable block',
        'description' => 'Shows a block from the shared library. Edit it once (Pages > Block library > Reusable blocks) and every page that uses it updates.',
        'fields'      => [
            ['name' => 'target', 'label' => 'Shared block', 'type' => 'select',
             'options' => $lib ?: ['' => '(no reusable block yet)'], 'default' => (string) array_key_first($lib)],
        ],
        'ref'         => true,
    ];

    return $types;
}
