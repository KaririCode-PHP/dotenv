<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Type\Detector;

use KaririCode\Dotenv\Contract\TypeDetector;
use KaririCode\Dotenv\Enum\ValueType;

/**
 * Detects integer values: optional sign followed by digits only.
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
        if ($value === '' || $value === '-' || $value === '+') {
            return null;
        }

        return preg_match('/\A[+-]?\d+\z/', $value) === 1 ? ValueType::Integer : null;
    }
}
