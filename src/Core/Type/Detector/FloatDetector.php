<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Type\Detector;

use KaririCode\Dotenv\Contract\TypeDetector;
use KaririCode\Dotenv\Enum\ValueType;

/**
 * Detects float values: digits with decimal point and optional exponent.
 *
 * Preconditions: none; any string may be passed.
 *
 * Thread-safety: stateless; one instance serves every caller.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\Type\Detector\FloatDetector;
 * use KaririCode\Dotenv\Enum\ValueType;
 *
 * $detector = new FloatDetector();
 *
 * assert($detector->detect('19.90') === ValueType::Float);
 * assert($detector->detect('1990') === null);   // no decimal point
 * ```
 *
 * References: ADR-003, SPEC-003. ARFA 1.3 P1: pure detection.
 *
 * @since   4.0.0 ARFA 1.3
 *
 * @api
 */
final readonly class FloatDetector implements TypeDetector
{
    #[\Override]
    public function priority(): int
    {
        return 170;
    }

    #[\Override]
    public function detect(#[\SensitiveParameter] string $value): ?ValueType
    {
        if ($value === '') {
            return null;
        }

        // Must contain a dot or exponent marker to be float (not integer)
        if (!str_contains($value, '.') && !str_contains(strtolower($value), 'e')) {
            return null;
        }

        return preg_match('/\A[+-]?(\d+\.?\d*|\d*\.?\d+)([eE][+-]?\d+)?\z/', $value) === 1
            ? ValueType::Float
            : null;
    }
}
