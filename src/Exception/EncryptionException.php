<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Exception;

use KaririCode\Exception\RuntimeException as RuntimeBase;
use KaririCode\Exception\ErrorCode;

// ── Exception: EncryptionException ───────────────────────────────────
// An encryption or decryption that did not complete (2750–2759).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports an AES-256-GCM operation that failed: OpenSSL refused to
 * encrypt, a stored payload is not valid base64 or too short to hold the
 * nonce and tag, or the tag does not verify, which means a wrong key or a
 * tampered value. Neither the plaintext, the payload nor the key appears
 * in the message. A key of the wrong size is a ConfigurationException.
 *
 * Preconditions: built only through its named constructors; the reason
 * of `encryptionFailed()` is OpenSSL's error string.
 * OpenSSL's error is typed data, `$opensslError`, never part of a message
 * (Specification 4.8.1 §8.4; ADR-012).
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\Security\Encryptor;
 * use KaririCode\Dotenv\Core\Security\KeyPair;
 * use KaririCode\Dotenv\Exception\EncryptionException;
 * use KaririCode\Dotenv\Exception\EnvCode;
 *
 * $stored = new Encryptor(KeyPair::generate()->privateKey)->encrypt('s3cr3t');
 *
 * try {
 *     new Encryptor(KeyPair::generate()->privateKey)->decrypt($stored);
 * } catch (EncryptionException $e) {
 *     $refused = $e->errorCode;   // another key, or a tampered value
 * }
 *
 * assert(isset($refused));
 * assert($refused === EnvCode::DecryptionFailed);
 * ```
 *
 * References: ADR-004, SPEC-004, ADR-010, ADR-012; Spec V4.3.3 §8.4 (Runtime
 * family). ARFA 1.3 P5: coded failures.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
final class EncryptionException extends RuntimeBase implements DotenvException
{
    /** OpenSSL's own error, for the operator; never part of the message. */
    public private(set) ?string $opensslError = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-012).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function encryptionRefused(?string $opensslError): self
    {
        $refused = new self(EnvCode::EncryptionFailed, 'Encryption failed: OpenSSL could not encrypt the value.');
        $refused->opensslError = $opensslError;

        return $refused;
    }

    public static function malformedPayload(): self
    {
        return new self(EnvCode::MalformedPayload, 'Invalid encrypted payload: malformed base64 or too short.');
    }

    public static function decryptionFailed(): self
    {
        return new self(EnvCode::DecryptionFailed, 'Decryption failed — wrong key, corrupted payload, or the value of another variable.');
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use encryptionRefused(), which keeps OpenSSL's error out of the message (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function encryptionFailed(string $reason): self
    {
        return new self(EnvCode::EncryptionFailed, "Encryption failed: {$reason}");
    }
}
