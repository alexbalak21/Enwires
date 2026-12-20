<?php
declare(strict_types=1);
namespace Enwires\Service;

use Enwires\Settings;

/** Notification email for a contact message. Uses PHP mail(); swap this class for SMTP (e.g. Symfony Mailer) if the host's mail() is unreliable. */
final class Mailer
{
    public static function sendContact(array $v, string $lang): bool
    {
        $to = Settings::site()['contact_recipient'];
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
        $host = preg_replace('/^www\./', '', (string) parse_url(\Enwires\Config::get('site_url'), PHP_URL_HOST));
        $from = 'noreply@' . $host;                           // sent from our own domain; the visitor is in Reply-To
        $subject = '[Contact] ' . self::oneLine($v['subject'] !== '' ? $v['subject'] : 'New message from ' . $v['name']);
        $body = "Name: {$v['name']}\nEmail: {$v['email']}\nPhone: {$v['phone']}\nLanguage: $lang\n\n{$v['message']}\n";
        $headers = ['From: ' . $from, 'Reply-To: ' . self::oneLine($v['email']), 'Content-Type: text/plain; charset=UTF-8', 'MIME-Version: 1.0'];
        return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, implode("\r\n", $headers));
    }
    private static function oneLine(string $s): string { return trim((string) preg_replace('/[\r\n]+/', ' ', $s)); }
}
