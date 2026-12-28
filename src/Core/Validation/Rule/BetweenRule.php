<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Validation\Rule;

use KaririCode\Dotenv\Contract\ValidationRule;

/**
 * Passes a numeric value inside the closed range [min, max].
 *
 * Preconditions: min is not greater than max.
 *
 * Thread-safety: immutable; safe to share between fibers and requests.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\Validation\Rule\BetweenRule;
 *
 * $port = new BetweenRule(1, 65535);
 *
 * assert($port->passes('8080'));
 * assert(!$port->passes('70000'));
 * ```
 *
 * References: ADR-008, SPEC-005. ARFA 1.3 P5: messages name variables, not
 * values.
 *
 * @api
 */
final readonly class BetweenRule implements ValidationRule
{
    public function __construct(
        private int|float $min,
        private int|float $max,
    ) {}

    #[\Override]
    public function passes(#[\SensitiveParameter] string $value): bool
    {
        if (!is_numeric($value)) {
            return false;
        }

        $numeric = (float) $value;

        return $numeric >= $this->min && $numeric <= $this->max;
    }

    #[\Override]
    public function message(): string
    {
        return "{name} must be between {$this->min} and {$this->max}.";
    }
}
