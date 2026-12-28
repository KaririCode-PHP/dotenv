<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Validation\Rule;

use KaririCode\Dotenv\Contract\ValidationRule;

/**
 * Passes a signed integer literal.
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
 * use KaririCode\Dotenv\Core\Validation\Rule\IsIntegerRule;
 *
 * $rule = new IsIntegerRule();
 *
 * assert($rule->passes('-10'));
 * assert(!$rule->passes('10.5'));
 * ```
 *
 * References: ADR-008, SPEC-005. ARFA 1.3 P5: messages name variables, not
 * values.
 *
 * @api
 */
final readonly class IsIntegerRule implements ValidationRule
{
    #[\Override]
    public function passes(#[\SensitiveParameter] string $value): bool
    {
        return preg_match('/\A[+-]?\d+\z/', $value) === 1;
    }

    #[\Override]
    public function message(): string
    {
        return '{name} must be an integer.';
    }
}
