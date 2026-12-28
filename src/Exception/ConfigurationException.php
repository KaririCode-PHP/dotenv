<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use KaririCode\Exception\ErrorCode;

// ── Exception: ConfigurationException ────────────────────────────────
// Settings the loader cannot work with (2720–2729).
// ─────────────────────────────────────────────────────────────────────

/**
 * Rejects a setting before any value is read: an environment name that
 * could escape the project directory, an empty CSV separator, a CLI
 * option outside its allowed values, a validation pattern that does not
 * compile, or an encryption key of the wrong size. A key is described,
 * never echoed. It extends InvalidArgumentException through the
 * Configuration base.
 *
 * Preconditions: built only through its named constructors.
 * No message repeats a rejected value (E-047); what a handler reads is
 * typed data: `$option`, `$allowed` and `$pattern` (Specification 4.8.1
 * §8.4; ADR-012).
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\Security\Encryptor;
 * use KaririCode\Dotenv\Exception\ConfigurationException;
 * use KaririCode\Dotenv\Exception\EnvCode;
 *
 * try {
 *     new Encryptor('too-short');
 * } catch (ConfigurationException $e) {
 *     $refused = $e->errorCode;
 * }
 *
 * assert(isset($refused));
 * assert($refused === EnvCode::InvalidEncryptionKey);
 * ```
 *
 * References: ADR-004, ADR-007, ADR-010, ADR-012; Spec V4.3.3 §8.4 (Configuration
 * family). ARFA 1.3 P5: coded failures.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
final class ConfigurationException extends ConfigurationBase implements DotenvException
{
    /** The option a value was given for (2722). */
    public private(set) ?string $option = null;

    /** @var list<string> The values the option accepts (2722). */
    public private(set) array $allowed = [];

    /** The regular expression that does not compile (2723); a pattern of the calling code, never a variable's value. */
    public private(set) ?string $pattern = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-012).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    /** The rejected name is never repeated (E-047). */
    public static function environmentNameInvalid(): self
    {
        return new self(
            EnvCode::InvalidEnvironmentName,
            "Invalid environment name. Use letters, digits, '_' or '-' (e.g. production, staging-eu).",
        );
    }

    public static function emptySeparator(): self
    {
        return new self(EnvCode::EmptySeparator, 'CSV separator must be a non-empty string.');
    }

    /**
     * The rejected value is never repeated (E-047).
     *
     * @param list<string> $allowed
     */
    public static function optionValueNotAllowed(string $option, array $allowed): self
    {
        $invalid = new self(EnvCode::InvalidOption, "Invalid value for --{$option}. Allowed: " . implode(', ', $allowed) . '.');
        $invalid->option = $option;
        $invalid->allowed = $allowed;

        return $invalid;
    }

    public static function invalidRegex(string $pattern): self
    {
        $invalid = new self(EnvCode::InvalidRegexPattern, 'Invalid regular expression: it is empty or does not compile.');
        $invalid->pattern = $pattern;

        return $invalid;
    }

    public static function invalidEncryptionKey(): self
    {
        return new self(EnvCode::InvalidEncryptionKey, 'Encryption key must be 32 raw bytes or a 64-character hex string (256-bit).');
    }

    public static function invalidPrivateKey(): self
    {
        return new self(EnvCode::InvalidPrivateKey, 'Private key must be a 64-character hex string (256-bit).');
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use environmentNameInvalid(), whose message never repeats the rejected name (Specification 4.8.1 §8.4, E-047; ADR-012).
     */
    public static function invalidEnvironmentName(string $name): self
    {
        return new self(
            EnvCode::InvalidEnvironmentName,
            'Invalid environment name ' . self::quote($name) . ". Use letters, digits, '_' or '-' (e.g. production, staging-eu).",
        );
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use optionValueNotAllowed(), whose message never repeats the rejected value (Specification 4.8.1 §8.4, E-047; ADR-012).
     */
    public static function invalidOption(string $option, string $value, string $allowed): self
    {
        $invalid = new self(EnvCode::InvalidOption, "Invalid value '{$value}' for --{$option}. Allowed: {$allowed}.");
        $invalid->option = $option;

        return $invalid;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use invalidRegex(), whose message never repeats the pattern (Specification 4.8.1 §8.4, E-047; ADR-012).
     */
    public static function invalidRegexPattern(string $pattern): self
    {
        $invalid = new self(EnvCode::InvalidRegexPattern, 'Invalid regular expression: ' . self::quote($pattern));
        $invalid->pattern = $pattern;

        return $invalid;
    }
}
