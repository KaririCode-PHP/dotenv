<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Validation\Rule;

use KaririCode\Dotenv\Contract\ValidationRule;

/**
 * Checks that a flag such as `APP_DEBUG` was written as one: true, false, yes, no, on, off, 1 or 0, in any case.
 *
 * It is not the type the variable gets. The type system reads `1` and `0` as
 * integers, so a variable that passes with one of them loads as an int; it
 * reads `(true)` and `(false)` as booleans, which this rule refuses.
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
 * use KaririCode\Dotenv\Core\Type\TypeSystem;
 * use KaririCode\Dotenv\Core\Validation\Rule\IsBooleanRule;
 *
 * $rule = new IsBooleanRule();
 *
 * assert($rule->passes('Off'));
 * assert(!$rule->passes('maybe'));
 * assert($rule->passes('1') && new TypeSystem()->resolve('1') === 1);
 * assert(!$rule->passes('(true)') && new TypeSystem()->resolve('(true)') === true);
 * ```
 *
 * References: ADR-008, SPEC-005. ARFA 1.3 P5: messages name variables, not
 * values.
 *
 * @api
 */
final readonly class IsBooleanRule implements ValidationRule
{
    private const array ACCEPTED = ['true', 'false', '1', '0', 'yes', 'no', 'on', 'off'];

    #[\Override]
    public function passes(#[\SensitiveParameter] string $value): bool
    {
        return in_array(needle: strtolower($value), haystack: self::ACCEPTED, strict: true);
    }

    #[\Override]
    public function message(): string
    {
        return '{name} must be a boolean (true/false, yes/no, on/off, 1/0).';
    }
}
