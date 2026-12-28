<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Type\Detector;

use KaririCode\Dotenv\Contract\TypeDetector;
use KaririCode\Dotenv\Enum\ValueType;

/**
 * Detects JSON object values: strings wrapped in curly braces that decode successfully.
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
 * use KaririCode\Dotenv\Core\Type\Detector\JsonDetector;
 * use KaririCode\Dotenv\Enum\ValueType;
 *
 * $detector = new JsonDetector();
 *
 * assert($detector->detect('{"retries": 3}') === ValueType::Json);
 * assert($detector->detect('{retries: 3}') === null);
 * ```
 *
 * References: ADR-003, SPEC-003. ARFA 1.3 P1: pure detection.
 *
 * @since   4.0.0 ARFA 1.3
 *
 * @api
 */
final readonly class JsonDetector implements TypeDetector
{
    #[\Override]
    public function priority(): int
    {
        return 160;
    }

    #[\Override]
    public function detect(#[\SensitiveParameter] string $value): ?ValueType
    {
        $trimmed = trim($value);

        if (!str_starts_with($trimmed, '{') || !str_ends_with($trimmed, '}')) {
            return null;
        }

        json_decode($trimmed);

        return json_last_error() === JSON_ERROR_NONE ? ValueType::Json : null;
    }
}
