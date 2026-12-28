<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Validation\Rule;

use KaririCode\Dotenv\Contract\ValidationRule;

/**
 * Passes a value with at least one character that is not whitespace.
 *
 * Preconditions: none; any string may be passed.
 *
 * Thread-safety: immutable; safe to share between fibers and requests.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\Validation\Rule\NotEmptyRule;
 *
 * $rule = new NotEmptyRule();
 *
 * assert($rule->passes('Corner Bakery'));
 * assert(!$rule->passes('   '));
 * ```
 *
 * References: ADR-008, SPEC-005. ARFA 1.3 P5: messages name variables, not
 * values.
 *
 * @api
 */
final readonly class NotEmptyRule implements ValidationRule
{
    #[\Override]
    public function passes(#[\SensitiveParameter] string $value): bool
    {
        return trim($value) !== '';
    }

    #[\Override]
    public function message(): string
    {
        return '{name} must not be empty.';
    }
}
