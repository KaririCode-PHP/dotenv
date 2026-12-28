<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Validation\Rule;

use KaririCode\Dotenv\Contract\ValidationRule;

/**
 * Passes a value FILTER_VALIDATE_EMAIL accepts.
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
 * use KaririCode\Dotenv\Core\Validation\Rule\EmailRule;
 *
 * $rule = new EmailRule();
 *
 * assert($rule->passes('orders@example.com'));
 * assert(!$rule->passes('orders.example.com'));
 * ```
 *
 * References: ADR-008, SPEC-005. ARFA 1.3 P5: messages name variables, not
 * values.
 *
 * @api
 */
final readonly class EmailRule implements ValidationRule
{
    #[\Override]
    public function passes(#[\SensitiveParameter] string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    #[\Override]
    public function message(): string
    {
        return '{name} must be a valid email address.';
    }
}
