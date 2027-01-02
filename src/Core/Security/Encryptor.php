<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Security;

use KaririCode\Dotenv\Exception\ConfigurationException;
use KaririCode\Dotenv\Exception\EncryptionException;

/**
 * Keeps one .env value secret in a file that can be committed: only a holder of
 * the key can read it, and an altered payload is refused (AES-256-GCM).
 *
 * Wire format: `encrypted:` + base64(nonce[12] ‖ ciphertext[n] ‖ tag[16]).
 * A fresh random nonce is generated for every encryption, so encrypting
 * the same plaintext twice yields different payloads.
 *
 * Uses PHP's ext-openssl (bundled in standard PHP distributions).
 * No external tools or runtimes required — decryption is local and instant.
 *
 * Preconditions: ext-openssl is loaded; the key is 32 raw bytes or 64 hex
 * characters.
 *
 * Thread-safety: immutable; safe to share. Every encrypt() draws a fresh
 * nonce from random_bytes().
 *
 * Side effects: none beyond reading the CSPRNG.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\Security\Encryptor;
 * use KaririCode\Dotenv\Core\Security\KeyPair;
 *
 * $encryptor = new Encryptor(KeyPair::generate()->privateKey);
 *
 * $stored = $encryptor->encrypt('s3cr3t');   // a new nonce each time
 *
 * assert(Encryptor::isEncrypted($stored));
 * assert($encryptor->decrypt($stored) === 's3cr3t');
 * ```
 *
 * References: ADR-004, SPEC-004. ASVS 5.0 V11 (cryptography).
 *
 * @since   4.3.0
 *
 * @api
 */
final readonly class Encryptor
{
    private const string CIPHER = 'aes-256-gcm';
    private const int NONCE_LENGTH = 12;
    private const int TAG_LENGTH = 16;
    private const int KEY_LENGTH = 32;
    private const string PREFIX = 'encrypted:';

    /** A value that is bound to the name of its variable; ":" is no character of Base64, so an older release refuses it. */
    private const string NAMED_PREFIX = 'encrypted:v2:';

    private string $key;

    /**
     * @param string $key 64-char hex string (256-bit key) or 32 raw bytes.
     *
     * @throws ConfigurationException When the key is not 256 bits.
     */
    public function __construct(#[\SensitiveParameter] string $key)
    {
        if (preg_match('/\A[0-9a-fA-F]{64}\z/', $key) === 1) {
            $key = (string) hex2bin($key);
        }

        if (strlen($key) !== self::KEY_LENGTH) {
            throw ConfigurationException::invalidEncryptionKey();
        }

        $this->key = $key;
    }

    /**
     * With the name of the variable, the value opens under that name only: GCM
     * authenticates it, so two values that somebody swapped are refused.
     *
     * @param string|null $name Name of the variable; null binds the value to none, as every release before 5.3 did.
     *
     * @throws EncryptionException When OpenSSL rejects the operation.
     */
    public function encrypt(#[\SensitiveParameter] string $plaintext, ?string $name = null): string
    {
        $nonce = random_bytes(self::NONCE_LENGTH);
        $tag = '';

        // The backslash is needed: without it, the tracing JIT of PHP before 8.4.29 and 8.5.14 loses $tag (php-src GH-25359).
        $ciphertext = \openssl_encrypt(
            data: $plaintext,
            cipher_algo: self::CIPHER,
            passphrase: $this->key,
            options: OPENSSL_RAW_DATA,
            iv: $nonce,
            tag: $tag,
            aad: $name ?? '',
            tag_length: self::TAG_LENGTH,
        );

        if ($ciphertext === false) {
            $error = openssl_error_string();

            throw EncryptionException::encryptionRefused($error === false ? null : $error);
        }

        return ($name === null ? self::PREFIX : self::NAMED_PREFIX) . base64_encode($nonce . $ciphertext . $tag);
    }

    /**
     * Decrypts an `encrypted:` payload. Any other value is returned unchanged.
     *
     * @param string|null $name Name of the variable that holds the payload; an `encrypted:v2:` one needs it.
     *
     * @throws EncryptionException On malformed payloads, a wrong key, tampering or the value of another variable.
     */
    public function decrypt(#[\SensitiveParameter] string $payload, ?string $name = null): string
    {
        if (!self::isEncrypted($payload)) {
            return $payload;
        }

        $isNamed = str_starts_with($payload, self::NAMED_PREFIX);
        $raw = base64_decode(substr($payload, strlen($isNamed ? self::NAMED_PREFIX : self::PREFIX)), true);

        // Empty plaintext is valid in GCM: 12-byte nonce + 0-byte ciphertext + 16-byte tag
        if ($raw === false || strlen($raw) < self::NONCE_LENGTH + self::TAG_LENGTH) {
            throw EncryptionException::malformedPayload();
        }

        $plaintext = openssl_decrypt(
            data: substr(string: $raw, offset: self::NONCE_LENGTH, length: -self::TAG_LENGTH),
            cipher_algo: self::CIPHER,
            passphrase: $this->key,
            options: OPENSSL_RAW_DATA,
            iv: substr(string: $raw, offset: 0, length: self::NONCE_LENGTH),
            tag: substr($raw, -self::TAG_LENGTH),
            aad: $isNamed ? (string) $name : '',
        );

        if ($plaintext === false) {
            throw EncryptionException::decryptionFailed();
        }

        return $plaintext;
    }

    /** The identifier of the key, which KeyPair::$publicId and `keygen` show; it does not tell the key. */
    public function keyId(): string
    {
        return KeyPair::fromPrivateKey(bin2hex($this->key))->publicId;
    }

    public static function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }
}
