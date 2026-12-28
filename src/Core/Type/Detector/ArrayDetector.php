<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Type\Detector;

use KaririCode\Dotenv\Contract\TypeDetector;
use KaririCode\Dotenv\Enum\ValueType;

/**
 * Detects JSON array values: strings wrapped in square brackets that decode successfully.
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
 * use KaririCode\Dotenv\Core\Type\Detector\ArrayDetector;
 * use KaririCode\Dotenv\Enum\ValueType;
 *
 * $detector = new ArrayDetector();
 *
 * assert($detector->detect('["pix","card"]') === ValueType::Array);
 * assert($detector->detect('[pix, card]') === null);   // not valid JSON
 * ```
 *
 * References: ADR-003, SPEC-003. ARFA 1.3 P1: pure detection.
 *
 * @since   4.0.0 ARFA 1.3
 *
 * @api
 */
final readonly class ArrayDetector implements TypeDetector
{
    #[\Override]
    public function priority(): int
    {
        return 150;
    }

    #[\Override]
    public function detect(#[\SensitiveParameter] string $value): ?ValueType
    {
        $trimmed = trim($value);

        if (!str_starts_with($trimmed, '[') || !str_ends_with($trimmed, ']')) {
            return null;
        }

        return is_array(json_decode($trimmed, true)) ? ValueType::Array : null;
    }
}
