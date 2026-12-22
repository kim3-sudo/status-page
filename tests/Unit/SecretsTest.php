<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Encryption of stored secrets (lib/secrets.php). No database. Key files are written to a
 * temporary folder, never to the real templates/secrets.php.
 */
final class SecretsTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/status-page-secrets-test-' . bin2hex(random_bytes(4));
        mkdir($this->folder, 0700);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->folder . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->folder);
    }

    private function key(): string
    {
        return random_bytes(SECRET_KEY_BYTES);
    }

    public function testAnEncryptedValueRoundTripsAndHidesThePlaintext(): void
    {
        $key = $this->key();
        $stored = secretEncrypt('smtp-password-123', 'settings:mail_password', $key);
        $this->assertStringStartsWith('enc1:', $stored);
        $this->assertStringNotContainsString('smtp-password-123', $stored);
        $this->assertSame('smtp-password-123', secretDecrypt($stored, 'settings:mail_password', $key));
    }

    public function testEachEncryptionUsesAFreshNonce(): void
    {
        $key = $this->key();
        $this->assertNotSame(
            secretEncrypt('same', 'ctx', $key),
            secretEncrypt('same', 'ctx', $key)
        );
    }

    public function testAValueCopiedToAnotherContextIsRefused(): void
    {
        $key = $this->key();
        $stored = secretEncrypt('JBSWY3DPEHPK3PXP', secretContextTotp(7), $key);
        $this->expectException(\SecretException::class);
        secretDecrypt($stored, secretContextTotp(8), $key);
    }

    public function testATamperedValueIsRefused(): void
    {
        $key = $this->key();
        $stored = secretEncrypt('secret', 'ctx', $key);
        $raw = base64_decode(substr($stored, 5), true);
        $raw[strlen($raw) - 1] = $raw[strlen($raw) - 1] ^ "\x01";
        $this->expectException(\SecretException::class);
        secretDecrypt('enc1:' . base64_encode($raw), 'ctx', $key);
    }

    public function testTheWrongKeyIsRefused(): void
    {
        $stored = secretEncrypt('secret', 'ctx', $this->key());
        $this->expectException(\SecretException::class);
        $this->expectExceptionMessage('does not match the encryption key');
        secretDecrypt($stored, 'ctx', $this->key());
    }

    public function testAPlainValueIsNotMistakenForEncrypted(): void
    {
        $this->expectException(\SecretException::class);
        secretDecrypt('plain-text', 'ctx', $this->key());
    }

    public function testReadingAPlainValueReturnsItUnchangedUntilItIsMigrated(): void
    {
        $this->assertSame('plain-text', secretReadValue('plain-text', 'ctx'));
    }

    public function testTruncatedValuesAreRefusedAsDamaged(): void
    {
        $this->expectException(\SecretException::class);
        $this->expectExceptionMessage('damaged');
        secretDecrypt('enc1:' . base64_encode('short'), 'ctx', $this->key());
    }

    public function testTheKeyFileIsCreatedOnceWithOwnerOnlyPermissions(): void
    {
        $path = $this->folder . '/secrets.php';
        $key = secretsCreateKey($path);
        $this->assertSame(SECRET_KEY_BYTES, strlen($key));
        $this->assertSame($key, secretsLoadKey($path));
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->assertSame(0600, fileperms($path) & 0777);
        }
        $this->expectException(\SecretException::class);
        secretsCreateKey($path);
    }

    public function testAMissingOrDamagedKeyFileIsReportedNotIgnored(): void
    {
        try {
            secretsLoadKey($this->folder . '/absent.php');
            $this->fail('A missing key must not be silently replaced');
        } catch (\SecretException $e) {
            $this->assertStringContainsString('missing', $e->getMessage());
        }

        $damaged = $this->folder . '/damaged.php';
        file_put_contents($damaged, "<?php\nreturn 'not-a-key';\n");
        try {
            secretsLoadKey($damaged);
            $this->fail('A damaged key must be refused');
        } catch (\SecretException $e) {
            $this->assertStringContainsString('damaged', $e->getMessage());
        }
    }

    public function testTheKeyFileRunsAsPhpSoItIsNeverServedAsText(): void
    {
        $path = $this->folder . '/secrets.php';
        $key = secretsCreateKey($path);
        ob_start();
        $loaded = include $path;
        $printed = ob_get_clean();
        $this->assertSame('', $printed, 'Loading the key file must not print anything');
        $this->assertSame(base64_encode($key), $loaded);
    }

    public function testContextsForTheTwoSecretsDiffer(): void
    {
        $this->assertNotSame(secretContextMailPassword(), secretContextTotp(1));
        $this->assertNotSame(secretContextTotp(1), secretContextTotp(2));
    }
}
