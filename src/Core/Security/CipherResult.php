<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Security;

/**
 * Outcome of encrypting or decrypting a whole .env file.
 *
 * Preconditions: `$changed` and `$skipped` list variable names, never values.
 *
 * Thread-safety: immutable; safe to share between fibers and requests.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\Security\Encryptor;
 * use KaririCode\Dotenv\Core\Security\EnvFileCipher;
 * use KaririCode\Dotenv\Core\Security\KeyPair;
 *
 * $cipher = new EnvFileCipher(new Encryptor(KeyPair::generate()->privateKey));
 *
 * $result = $cipher->encrypt("DB_PASSWORD=s3cr3t\nDB_URL=pgsql://\${DB_HOST}/shop");
 *
 * assert($result->changed === ['DB_PASSWORD']);
 * assert($result->skipped === ['DB_URL' => 'contains a variable reference']);
 * assert(!str_contains($result->content, 's3cr3t'));
 * ```
 *
 * References: ADR-004, SPEC-008. ARFA 1.3 P1: an immutable value.
 *
 * @since   4.5.0
 *
 * @api
 */
final readonly class CipherResult
{
    /**
     * @param string $content Rewritten file content.
     * @param list<string> $changed Names whose value was encrypted or decrypted.
     * @param array<string, string> $skipped Name → reason the value was left as written.
     */
    public function __construct(
        public string $content,
        public array $changed,
        public array $skipped,
    ) {}
}
