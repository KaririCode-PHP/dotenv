<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Validation\Rule;

use KaririCode\Dotenv\Contract\ValidationRule;

/**
 * Passes any value is_numeric() accepts, floats and exponents included.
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
 * use KaririCode\Dotenv\Core\Validation\Rule\IsNumericRule;
 *
 * $rule = new IsNumericRule();
 *
 * assert($rule->passes('19.90'));
 * assert($rule->passes('1e3'));
 * assert(!$rule->passes('19,90'));
 * ```
 *
 * References: ADR-008, SPEC-005. ARFA 1.3 P5: messages name variables, not
 * values.
 *
 * @api
 */
final readonly class IsNumericRule implements ValidationRule
{
    #[\Override]
    public function passes(#[\SensitiveParameter] string $value): bool
    {
        return is_numeric($value);
    }

    #[\Override]
    public function message(): string
    {
        return '{name} must be numeric.';
    }
}
