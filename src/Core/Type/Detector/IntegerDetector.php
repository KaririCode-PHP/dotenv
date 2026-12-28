<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Type\Detector;

use KaririCode\Dotenv\Contract\TypeDetector;
use KaririCode\Dotenv\Enum\ValueType;

/**
 * Detects integer values: optional sign followed by digits only, within the range
 * of a PHP int. A longer number is not detected, so it stays the text it is.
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
 * use KaririCode\Dotenv\Core\Type\Detector\IntegerDetector;
 * use KaririCode\Dotenv\Enum\ValueType;
 *
 * $detector = new IntegerDetector();
 *
 * assert($detector->detect('8080') === ValueType::Integer);
 * assert($detector->detect('80.80') === null);
 * assert($detector->detect('99999999999999999999') === null);
 * ```
 *
 * References: ADR-003, SPEC-003. ARFA 1.3 P1: pure detection.
 *
 * @since   4.0.0 ARFA 1.3
 *
 * @api
 */
final readonly class IntegerDetector implements TypeDetector
{
    #[\Override]
    public function priority(): int
    {
        return 180;
    }

    #[\Override]
    public function detect(#[\SensitiveParameter] string $value): ?ValueType
    {
        if (preg_match('/\A[+-]?0*(\d*)\z/', $value, $matches) !== 1 || in_array(needle: $value, haystack: ['', '-', '+'], strict: true)) {
            return null;
        }

        // The cast of a number out of range is the nearest int, whose digits differ
        return $matches[1] === '' || ltrim((string) (int) $value, '-') === $matches[1] ? ValueType::Integer : null;
    }
}
