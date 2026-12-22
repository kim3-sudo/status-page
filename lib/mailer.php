<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Sends email. Settings are edited under System Settings (admin/updatemail.php).
// Nothing here is called from a web request except the test-email button: normal
// mail is queued (lib/notifications.php) and sent by send-notifications.php.
//
// The SMTP password may instead be defined as MAIL_PASSWORD in templates/config.php.
// That keeps it out of the database. When it is defined, the settings form ignores
// the password field.

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/secrets.php';

use PHPMailer\PHPMailer\PHPMailer;

const MAIL_TRANSPORTS = ['off', 'smtp', 'sendmail'];
const MAIL_ENCRYPTIONS = ['none', 'starttls', 'tls'];
const MAIL_TIMEOUT_SECONDS = 15;

/** The mail settings and their defaults. Used by the installer and migration 0.4.0. */
function mailDefaultSettings(): array
{
    return [
        'mail_transport' => 'off',
        'mail_host' => '',
        'mail_port' => '587',
        'mail_encryption' => 'starttls',
        'mail_username' => '',
        'mail_password' => '',
        'mail_from_address' => '',
        'mail_from_name' => '',
        'site_url' => '',
    ];
}

/** A snapshot of the outgoing mail settings. The password is never shown or logged. */
final class MailConfig
{
    public function __construct(
        public readonly string $transport,
        public readonly string $host,
        public readonly int $port,
        public readonly string $encryption,
        public readonly string $username,
        public readonly string $password,
        public readonly string $fromAddress,
        public readonly string $fromName,
        // Set when the stored password could not be decrypted. Sending is refused with this message.
        public readonly ?string $secretProblem = null,
    ) {
    }
}

/**
 * Pure. Builds a MailConfig from raw setting values. $passwordOverride, when not
 * null, replaces the stored password (it comes from MAIL_PASSWORD).
 *
 * @param array<string, string> $settings
 */
function mailConfigFromSettings(array $settings, ?string $passwordOverride = null, ?string $secretProblem = null): MailConfig
{
    $transport = $settings['mail_transport'] ?? 'off';
    $encryption = $settings['mail_encryption'] ?? 'starttls';
    $port = (int)($settings['mail_port'] ?? '587');
    return new MailConfig(
        in_array($transport, MAIL_TRANSPORTS, true) ? $transport : 'off',
        trim((string)($settings['mail_host'] ?? '')),
        $port > 0 ? $port : 587,
        in_array($encryption, MAIL_ENCRYPTIONS, true) ? $encryption : 'starttls',
        trim((string)($settings['mail_username'] ?? '')),
        $passwordOverride ?? (string)($settings['mail_password'] ?? ''),
        trim((string)($settings['mail_from_address'] ?? '')),
        trim((string)($settings['mail_from_name'] ?? '')),
        $secretProblem,
    );
}

/** Reads the mail settings from the database. */
function loadMailConfig(Db $db): MailConfig
{
    $settings = [];
    foreach (array_keys(mailDefaultSettings()) as $key) {
        $settings[$key] = getSetting($db, $key);
    }
    $secretProblem = null;
    try {
        $settings['mail_password'] = secretReadValue($settings['mail_password'], secretContextMailPassword());
    } catch (SecretException $e) {
        $settings['mail_password'] = '';
        $secretProblem = 'The SMTP password cannot be read. ' . $e->getMessage();
    }
    $override = defined('MAIL_PASSWORD') ? (string)MAIL_PASSWORD : null;
    return mailConfigFromSettings($settings, $override, $secretProblem);
}

/**
 * Pure. Returns why this configuration cannot send mail, or null when it can. The
 * message names a setting, never a secret.
 */
function mailConfigProblem(MailConfig $config): ?string
{
    if ($config->secretProblem !== null) {
        return $config->secretProblem;
    }
    if ($config->transport === 'off') {
        return 'Email is turned off. Choose an outgoing mail method under System Settings.';
    }
    if ($config->fromAddress === '' || filter_var($config->fromAddress, FILTER_VALIDATE_EMAIL) === false) {
        return 'Set a valid From address under System Settings.';
    }
    if ($config->transport === 'smtp' && $config->host === '') {
        return 'Set the SMTP host under System Settings.';
    }
    if ($config->transport === 'smtp' && ($config->port < 1 || $config->port > 65535)) {
        return 'The SMTP port must be between 1 and 65535.';
    }
    return null;
}

/**
 * Sends one plain-text message. Throws RuntimeException with a short reason when the
 * message is not accepted. The reason never contains the password.
 */
function mailSendMessage(MailConfig $config, string $to, string $subject, string $text): void
{
    $problem = mailConfigProblem($config);
    if ($problem !== null) {
        throw new RuntimeException($problem);
    }

    $mail = new PHPMailer(true);
    try {
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Timeout = MAIL_TIMEOUT_SECONDS;
        // Use the From domain rather than this machine's name in Message-ID and the SMTP greeting.
        $mail->Hostname = (string)substr((string)strrchr($config->fromAddress, '@'), 1);
        if ($config->transport === 'sendmail') {
            $mail->isSendmail();
        } else {
            $mail->isSMTP();
            $mail->Host = $config->host;
            $mail->Port = $config->port;
            $mail->SMTPAuth = $config->username !== '';
            $mail->Username = $config->username;
            $mail->Password = $config->password;
            $mail->SMTPAutoTLS = $config->encryption !== 'none';
            if ($config->encryption === 'starttls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } elseif ($config->encryption === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            }
        }
        $mail->setFrom($config->fromAddress, $config->fromName);
        $mail->addAddress($to);
        $mail->Subject = $subject;
        $mail->isHTML(false);
        $mail->Body = $text;
        $mail->send();
    } catch (\Throwable $e) {
        // PHPMailer's message can include the server's reply. It is kept short and
        // the detail goes to the server log, not to the page.
        error_log('status-page: mail to a recipient failed: ' . $e->getMessage());
        throw new RuntimeException('The mail server did not accept the message.');
    }
}

/**
 * Pure. Checks the mail settings form. Returns ['values' => settings to store, 'error' => message or null].
 *
 * A blank password means "keep the stored one", so it is left out of 'values'. The
 * password is returned under 'values' only when a new one was typed.
 *
 * @param array<string, mixed> $input
 * @return array{values: array<string, string>, error: ?string}
 */
function mailSettingsFromInput(array $input): array
{
    $text = fn (string $key): string => trim((string)($input[$key] ?? ''));
    $transport = $text('mail_transport');
    $encryption = $text('mail_encryption');
    $host = $text('mail_host');
    $port = $text('mail_port');
    $username = $text('mail_username');
    $fromAddress = $text('mail_from_address');
    $fromName = $text('mail_from_name');
    $siteUrl = rtrim($text('site_url'), '/');
    $password = (string)($input['mail_password'] ?? '');

    $error = null;
    if (!in_array($transport, MAIL_TRANSPORTS, true)) {
        $error = 'Choose an outgoing mail method.';
    } elseif (!in_array($encryption, MAIL_ENCRYPTIONS, true)) {
        $error = 'Choose an encryption method.';
    } elseif (strlen($host) > 255 || preg_match('/[\s\x00-\x1f]/', $host)) {
        $error = 'The SMTP host must be a host name or address without spaces.';
    } elseif ($transport === 'smtp' && $host === '') {
        $error = 'Enter the SMTP host.';
    } elseif (!ctype_digit($port) || (int)$port < 1 || (int)$port > 65535) {
        $error = 'The SMTP port must be between 1 and 65535.';
    } elseif (strlen($username) > 255 || preg_match('/[\x00-\x1f]/', $username)) {
        $error = 'The username is too long or contains control characters.';
    } elseif (strlen($password) > 255 || preg_match('/[\x00-\x1f]/', $password)) {
        $error = 'The password is too long or contains control characters.';
    } elseif ($fromAddress !== '' && (strlen($fromAddress) > 255 || filter_var($fromAddress, FILTER_VALIDATE_EMAIL) === false)) {
        $error = 'Enter a valid From address, or leave it blank.';
    } elseif (mb_strlen($fromName) > 100 || preg_match('/[\x00-\x1f]/', $fromName)) {
        $error = 'The From name must be up to 100 characters.';
    } elseif ($siteUrl !== '' && (strlen($siteUrl) > 255 || preg_match('#^https?://[^\s]+$#i', $siteUrl) !== 1)) {
        $error = 'The public address must start with http:// or https://, or be left blank.';
    }

    $values = [
        'mail_transport' => $transport,
        'mail_host' => $host,
        'mail_port' => $port,
        'mail_encryption' => $encryption,
        'mail_username' => $username,
        'mail_from_address' => $fromAddress,
        'mail_from_name' => $fromName,
        'site_url' => $siteUrl,
    ];
    if ($password !== '') {
        $values['mail_password'] = $password;
    }
    return ['values' => $values, 'error' => $error];
}
