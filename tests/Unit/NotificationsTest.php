<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Email text, addresses, backoff and mail settings. Pure functions only. Nothing here
 * opens a connection to a mail server.
 */
final class NotificationsTest extends TestCase
{
    public function testBackoffDoublesAndStopsAtFourHours(): void
    {
        $this->assertSame(60, notificationBackoffSeconds(1));
        $this->assertSame(120, notificationBackoffSeconds(2));
        $this->assertSame(240, notificationBackoffSeconds(3));
        $this->assertSame(14400, notificationBackoffSeconds(20));
        $this->assertSame(14400, notificationBackoffSeconds(1000));
    }

    public function testHtmlUpdatesBecomePlainText(): void
    {
        $html = '<p>One</p><p>Two<br>three &amp; <strong>four</strong> &lt;b&gt;</p>';
        $this->assertSame("One\nTwo\nthree & four <b>", notificationPlainText($html));
    }

    public function testAddressesMustBeWellFormedAndSingleLine(): void
    {
        $this->assertTrue(isPlausibleEmail('ops@example.com'));
        $this->assertFalse(isPlausibleEmail('not an address'));
        $this->assertFalse(isPlausibleEmail("ops@example.com\nBcc: someone@example.com"));
        $this->assertFalse(isPlausibleEmail(str_repeat('a', 250) . '@example.com'));
    }

    public function testAddressesAreNormalisedForComparison(): void
    {
        $this->assertSame('ops@example.com', normalizeEmail("  Ops@Example.COM \n"));
    }

    public function testTokensAreSixtyFourHexCharacters(): void
    {
        $token = newSubscriberToken();
        $this->assertTrue(isSubscriberToken($token));
        $this->assertNotSame($token, newSubscriberToken());
        $this->assertFalse(isSubscriberToken(strtoupper($token)));
        $this->assertFalse(isSubscriberToken(substr($token, 0, 63)));
        $this->assertFalse(isSubscriberToken(''));
    }

    public function testMailConfigFallsBackToSafeDefaults(): void
    {
        $config = mailConfigFromSettings([
            'mail_transport' => 'carrier-pigeon',
            'mail_port' => '0',
            'mail_encryption' => 'rot13',
            'mail_password' => 'stored',
        ]);
        $this->assertSame('off', $config->transport);
        $this->assertSame(587, $config->port);
        $this->assertSame('starttls', $config->encryption);
        $this->assertSame('stored', $config->password);

        $overridden = mailConfigFromSettings(['mail_password' => 'stored'], 'from-config');
        $this->assertSame('from-config', $overridden->password);
    }

    public function testMailConfigReportsWhatIsMissing(): void
    {
        $off = mailConfigFromSettings([]);
        $this->assertStringContainsString('turned off', (string)mailConfigProblem($off));

        $noHost = mailConfigFromSettings(['mail_transport' => 'smtp', 'mail_from_address' => 'status@example.com']);
        $this->assertStringContainsString('SMTP host', (string)mailConfigProblem($noHost));

        $noFrom = mailConfigFromSettings(['mail_transport' => 'sendmail']);
        $this->assertStringContainsString('From address', (string)mailConfigProblem($noFrom));

        $ready = mailConfigFromSettings(['mail_transport' => 'smtp', 'mail_host' => 'smtp.example.com', 'mail_from_address' => 'status@example.com']);
        $this->assertNull(mailConfigProblem($ready));
    }

    public function testSendingWithoutAValidConfigurationFailsBeforeAnyConnection(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('turned off');
        mailSendMessage(mailConfigFromSettings([]), 'ops@example.com', 'Subject', 'Body');
    }

    public function testMailSettingsFormAcceptsAGoodSmtpConfiguration(): void
    {
        $parsed = mailSettingsFromInput([
            'mail_transport' => 'smtp',
            'mail_host' => 'smtp.example.com',
            'mail_port' => '587',
            'mail_encryption' => 'starttls',
            'mail_username' => 'status',
            'mail_password' => '',
            'mail_from_address' => 'status@example.com',
            'mail_from_name' => 'Status',
            'site_url' => 'https://status.example.com/',
        ]);
        $this->assertNull($parsed['error']);
        $this->assertSame('https://status.example.com', $parsed['values']['site_url']);
        $this->assertArrayNotHasKey('mail_password', $parsed['values'], 'A blank password keeps the stored one');
    }

    public function testATypedPasswordIsStored(): void
    {
        $parsed = mailSettingsFromInput(['mail_transport' => 'off', 'mail_encryption' => 'none', 'mail_port' => '25', 'mail_password' => 'new-secret']);
        $this->assertNull($parsed['error']);
        $this->assertSame('new-secret', $parsed['values']['mail_password']);
    }

    /** @return array<string, array{0: array<string, string>, 1: string}> */
    public static function badMailSettings(): array
    {
        $good = ['mail_transport' => 'smtp', 'mail_host' => 'smtp.example.com', 'mail_port' => '587', 'mail_encryption' => 'starttls'];
        return [
            'unknown transport' => [array_merge($good, ['mail_transport' => 'pigeon']), 'outgoing mail method'],
            'smtp without host' => [array_merge($good, ['mail_host' => '']), 'SMTP host'],
            'host with a space' => [array_merge($good, ['mail_host' => 'smtp example']), 'SMTP host must'],
            'port out of range' => [array_merge($good, ['mail_port' => '70000']), 'port must be'],
            'port not a number' => [array_merge($good, ['mail_port' => 'abc']), 'port must be'],
            'bad from address' => [array_merge($good, ['mail_from_address' => 'nope']), 'From address'],
            'public address not http' => [array_merge($good, ['site_url' => 'ftp://status.example.com']), 'http:// or https://'],
            'public address with spaces' => [array_merge($good, ['site_url' => 'https://status example.com']), 'http:// or https://'],
        ];
    }

    /** @param array<string, string> $input */
    public function testMailSettingsFormRefusesBadValues(): void
    {
        foreach (self::badMailSettings() as $name => [$input, $message]) {
            $parsed = mailSettingsFromInput($input);
            $this->assertNotNull($parsed['error'], $name);
            $this->assertStringContainsString($message, $parsed['error'], $name);
        }
    }

    public function testLinksInAnUpdateKeepTheirTextButNotTheirMarkup(): void
    {
        $text = notificationPlainText('<p>See <a href="https://example.com/x">the notes</a>.</p>');
        $this->assertSame('See the notes.', $text);
    }
}
