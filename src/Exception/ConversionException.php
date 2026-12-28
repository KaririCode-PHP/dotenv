<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Exception;

use KaririCode\Exception\ValidationException as ValidationBase;
use KaririCode\Exception\ErrorCode;

// ── Exception: ConversionException ───────────────────────────────────
// A value a caster or processor cannot convert (2740–2749).
// ─────────────────────────────────────────────────────────────────────

/**
 * Rejects a value that a processor or caster was asked to convert and
 * cannot: base64 that does not decode, or JSON of the wrong shape for the
 * caster. The value itself stays out of the message.
 *
 * Preconditions: built only through its named constructors.
 * The expected structure is typed data, `$expected` (Specification 4.8.1
 * §8.4; ADR-012).
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\Processor\Base64DecodeProcessor;
 * use KaririCode\Dotenv\Exception\ConversionException;
 * use KaririCode\Dotenv\Exception\EnvCode;
 *
 * try {
 *     new Base64DecodeProcessor()->process('not base64!', null);
 * } catch (ConversionException $e) {
 *     $refused = $e->errorCode;
 * }
 *
 * assert(isset($refused));
 * assert($refused === EnvCode::InvalidBase64);
 * ```
 *
 * References: SPEC-003, SPEC-007, ADR-010, ADR-012; Spec V4.3.3 §8.4 (Validation
 * family). ARFA 1.3 P5: coded failures.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
final class ConversionException extends ValidationBase implements DotenvException
{
    /** The JSON structure the cast expected: "JSON array" or "JSON object" (2741). */
    public private(set) ?string $expected = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-012).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function invalidBase64(): self
    {
        return new self(EnvCode::InvalidBase64, 'Invalid base64 value: cannot decode.');
    }

    public static function jsonStructureExpected(string $expected): self
    {
        $mismatch = new self(EnvCode::JsonStructureExpected, "Value is valid JSON but not a {$expected}.");
        $mismatch->expected = $expected;

        return $mismatch;
    }
}
