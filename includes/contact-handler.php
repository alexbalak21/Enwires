<?php
// Contact form processing, shared by every page that has a "Contact form" block
// (contact.php and page.php both call enw_contact_handle()).
//
// It validates a POST, sends the email, and hands the result to the block that draws
// the form through $GLOBALS['enw_contact'] = ['submitted' => bool, 'errors' => [...], 'values' => [...]].
// Pages without a contact-form block are left alone.

require_once __DIR__ . '/contact-mailer.php';

function enw_contact_handle($pageKey) {
    $cf = null;
    foreach (enw_page_blocks($pageKey) as $block) {
        $block = enw_resolve_ref($block);
        if ($block !== null && $block['type'] === 'contact-form') {
            $cf = $block['fields'];
            break;
        }
    }
    if ($cf === null) {
        return;
    }

    // Email shown on this page comes from the admin (Header & footer).
    $siteLayout = enw_layout();
    $contactEmail = $siteLayout['footer']['email'] !== '' ? $siteLayout['footer']['email'] : $siteLayout['contact_recipient'];

    // Texts: from the block, with the old keys as a fallback.
    $cfText = function ($key, $legacyKey) use ($cf) {
        return (isset($cf[$key]) && $cf[$key] !== '') ? $cf[$key] : t($legacyKey);
    };

    $blank = ['name' => '', 'email' => '', 'phone' => '', 'subject' => '', 'message' => ''];
    $formSubmitted = false;
    $formErrors = [];
    $values = $blank;

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        foreach ($values as $key => $default) {
            $values[$key] = trim($_POST[$key] ?? '');
        }

        if ($values['name'] === '') {
            $formErrors[] = $cfText('error_name', 'contact.form.error_name');
        }
        if ($values['email'] === '' || !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
            $formErrors[] = $cfText('error_email', 'contact.form.error_email');
        }
        if ($values['message'] === '') {
            $formErrors[] = $cfText('error_message', 'contact.form.error_message');
        }

        // Honeypot: real visitors never see/fill this field, bots usually do.
        // Pretend success so the bot doesn't retry.
        if (!empty($_POST['website'])) {
            $formSubmitted = true;
            $values = $blank;
        } elseif (empty($formErrors)) {
            if (send_contact_email($values, CURRENT_LANG)) {
                $formSubmitted = true;
                $values = $blank;
            } else {
                // Keep what the visitor typed so they don't lose their message.
                $sendError = (isset($cf['error_send']) && $cf['error_send'] !== '')
                    ? $cf['error_send']
                    : 'Sorry, your message could not be sent. Please email us directly at {email}.';
                $formErrors[] = str_replace('{email}', $contactEmail, $sendError);
            }
        }
    }

    $GLOBALS['enw_contact'] = ['submitted' => $formSubmitted, 'errors' => $formErrors, 'values' => $values];
}
