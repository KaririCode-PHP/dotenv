<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Exception;

use KaririCode\Exception\ValidationException as ValidationBase;
use KaririCode\Exception\ErrorCode;

// ── Exception: ParseException ────────────────────────────────────────
// .env content that breaks the syntax (2700–2709).
// ─────────────────────────────────────────────────────────────────────

/**
 * Rejects .env content the parser cannot read: a variable name outside
 * the allowed pattern, or a quoted value that never closes. The message
 * names the file and the 1-based line; the offending value is never part
 * of it, so a secret on a broken line does not reach a log.
 *
 * Preconditions: built only through its named constructors; the file path
 * is the one the caller passed to the parser.
 * The line and the file are typed data, `$lineNumber` and `$filePath`;
 * no message repeats the rejected name (Specification 4.8.1 §8.4, E-047;
 * ADR-012).
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\DotenvParser;
 * use KaririCode\Dotenv\Exception\ParseException;
 *
 * try {
 *     new DotenvParser()->parse("SHOP_NAME=Bakery\nDB_PASSWORD=\"s3cr3t", '.env');
 * } catch (ParseException $e) {
 *     $line = $e->lineNumber;
 *     $message = $e->getMessage();
 * }
 *
 * assert(isset($line, $message));
 * assert($line === 2 && !str_contains($message, 's3cr3t'));
 * ```
 *
 * References: SPEC-002, ADR-010, ADR-012; Spec V4.3.3 §8.4 (Validation family).
 * ARFA 1.3 P5: coded failures.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
final class ParseException extends ValidationBase implements DotenvException
{
    /** The line of the file that breaks the rule. */
    public private(set) ?int $lineNumber = null;

    /** The environment file. */
    public private(set) ?string $filePath = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-012).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    /** The rejected name is never repeated (E-047). */
    public static function variableNameInvalid(int $lineNumber, string $filePath, bool $strict = false): self
    {
        $pattern = $strict
            ? '[A-Z][A-Z0-9_]* (uppercase letters, digits, underscores)'
            : '[A-Za-z_][A-Za-z0-9_.]* (letters, digits, underscores, dots)';
        $invalid = new self(
            EnvCode::InvalidVariableName,
            "Invalid variable name at line {$lineNumber} in " . self::quote($filePath) . ". Names must match {$pattern}.",
        );
        $invalid->lineNumber = $lineNumber;
        $invalid->filePath = $filePath;

        return $invalid;
    }

    public static function unterminatedQuote(int $lineNumber, string $filePath): self
    {
        $unterminated = new self(EnvCode::UnterminatedQuote, "Unterminated quoted value at line {$lineNumber} in " . self::quote($filePath));
        $unterminated->lineNumber = $lineNumber;
        $unterminated->filePath = $filePath;

        return $unterminated;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use variableNameInvalid(), whose message never repeats the rejected name (Specification 4.8.1 §8.4, E-047; ADR-012).
     */
    public static function invalidVariableName(string $name, int $lineNumber, string $filePath, bool $strict = false): self
    {
        $pattern = $strict
            ? '[A-Z][A-Z0-9_]* (uppercase letters, digits, underscores)'
            : '[A-Za-z_][A-Za-z0-9_.]* (letters, digits, underscores, dots)';
        $invalid = new self(
            EnvCode::InvalidVariableName,
            'Invalid variable name ' . self::quote($name) . " at line {$lineNumber} in " . self::quote($filePath) . ". Names must match {$pattern}.",
        );
        $invalid->lineNumber = $lineNumber;
        $invalid->filePath = $filePath;

        return $invalid;
    }
}
