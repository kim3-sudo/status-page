<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Encryption for secrets kept in the database: the SMTP password and each user's TOTP
// secret.
//
// The key is 256 bits, kept in a PHP file (templates/secrets.php by default). The file
// returns the key, so a web request for it runs the file and shows nothing. Keep a copy
// of the key with your database backups. Without it, the stored secrets cannot be read,
// and TOTP sign-in fails for everyone until they are re-enrolled.
//
// Each value is encrypted with AES-256-GCM. The context (for example, which setting or
// which user the value belongs to) is authenticated with the value. A value copied to
// another row therefore fails to decrypt.
//
// Stored form: "enc1:" followed by base64 of nonce (12 bytes), tag (16 bytes), ciphertext.

const SECRET_PREFIX = 'enc1:';
const SECRET_KEY_BYTES = 32;
const SECRET_CIPHER = 'aes-256-gcm';

/** A secret could not be encrypted or decrypted. The message names the cause, never the secret. */
final class SecretException extends RuntimeException
{
}

/** Where the key file lives. A SECRETS_KEY_FILE constant in templates/config.php overrides it. */
function secretsKeyPath(): string
{
    return defined('SECRETS_KEY_FILE') ? (string)SECRETS_KEY_FILE : __DIR__ . '/../templates/secrets.php';
}

/** Pure. True when a stored value is encrypted (it has the prefix). */
function secretIsEncrypted(string $stored): bool
{
    return str_starts_with($stored, SECRET_PREFIX);
}

/**
 * Creates the key file with a new random key. Fails if the file already exists, so a
 * working key is never overwritten. The file is made readable only by its owner.
 */
function secretsCreateKey(string $path): string
{
    $key = random_bytes(SECRET_KEY_BYTES);
    $body = "<?php\n"
        . "// Encryption key for secrets stored in the database. Back this file up with your\n"
        . "// database. Without it, the stored mail password and two-factor secrets are lost.\n"
        . "// Do not share it, and do not put it in version control.\n"
        . "return '" . base64_encode($key) . "';\n";

    $handle = @fopen($path, 'x');
    if ($handle === false) {
        throw new SecretException('The encryption key file could not be created at ' . basename($path) . '. Check that the folder is writable.');
    }
    fwrite($handle, $body);
    fclose($handle);
    @chmod($path, 0600);
    return $key;
}

/** Reads the key, or throws a SecretException saying why it cannot be used. */
function secretsLoadKey(string $path): string
{
    if (!is_file($path)) {
        throw new SecretException('The encryption key file is missing.');
    }
    $value = @include $path;
    $key = is_string($value) ? base64_decode($value, true) : false;
    if ($key === false || strlen($key) !== SECRET_KEY_BYTES) {
        throw new SecretException('The encryption key file is damaged.');
    }
    return $key;
}

/** The key to encrypt with. Creates the key file on first use. */
function secretsKeyForWriting(): string
{
    $path = secretsKeyPath();
    if (!is_file($path)) {
        return secretsCreateKey($path);
    }
    return secretsLoadKey($path);
}

/** The key to decrypt with. Never creates a key. */
function secretsKeyForReading(): string
{
    return secretsLoadKey(secretsKeyPath());
}

/** Pure given the key. Encrypts $plain, bound to $context. */
function secretEncrypt(string $plain, string $context, string $key): string
{
    $nonce = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, SECRET_CIPHER, $key, OPENSSL_RAW_DATA, $nonce, $tag, $context, 16);
    if ($cipher === false) {
        throw new SecretException('The secret could not be encrypted.');
    }
    return SECRET_PREFIX . base64_encode($nonce . $tag . $cipher);
}

/**
 * Decrypts a stored value that $context and $key match. Throws SecretException if the
 * value is not encrypted, is damaged, or was bound to another context.
 */
function secretDecrypt(string $stored, string $context, string $key): string
{
    if (!secretIsEncrypted($stored)) {
        throw new SecretException('The secret is stored without encryption.');
    }
    $raw = base64_decode(substr($stored, strlen(SECRET_PREFIX)), true);
    if ($raw === false || strlen($raw) < 28) {
        throw new SecretException('The stored secret is damaged.');
    }
    $nonce = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $plain = openssl_decrypt($cipher, SECRET_CIPHER, $key, OPENSSL_RAW_DATA, $nonce, $tag, $context);
    if ($plain === false) {
        throw new SecretException('The stored secret does not match the encryption key.');
    }
    return $plain;
}

/** Encrypts a value for storage, creating the key if needed. */
function secretStoreValue(string $plain, string $context): string
{
    return secretEncrypt($plain, $context, secretsKeyForWriting());
}

/** Reads a stored value, decrypting it when it is encrypted. Plain values are returned unchanged. */
function secretReadValue(string $stored, string $context): string
{
    if (!secretIsEncrypted($stored)) {
        return $stored;
    }
    return secretDecrypt($stored, $context, secretsKeyForReading());
}

/** Context string for the SMTP password setting. */
function secretContextMailPassword(): string
{
    return 'settings:mail_password';
}

/** Context string for a user's TOTP secret. Binds it to the user's row. */
function secretContextTotp(int $userId): string
{
    return 'users:user_totpsecret:' . $userId;
}

/** A short status for the admin page: whether the key file is present and usable. */
function secretsKeyStatus(): string
{
    $path = secretsKeyPath();
    if (!is_file($path)) {
        return 'missing';
    }
    try {
        secretsLoadKey($path);
    } catch (SecretException $e) {
        return 'damaged';
    }
    return is_readable($path) && (fileperms($path) & 0077) !== 0 ? 'present, but readable by others' : 'present';
}
