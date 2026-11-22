<?php
if (!isset($lang)) { $lang = 'en'; }
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/contact-handler.php';

// The page's texts and layout are blocks, edited in /admin/builder.php?page=contact (live preview).
// The form itself is processed by includes/contact-handler.php (shared with every page that has a form).
$pageTitle = t('contact.meta.title');
$pageDescription = t('contact.meta.description');
$pageKeywords = t('contact.meta.keywords');

enw_contact_handle('contact');

require_once __DIR__ . '/includes/header.php';
enw_render_blocks('contact');
?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
