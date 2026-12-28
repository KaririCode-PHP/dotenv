<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Validation\Rule;

use KaririCode\Dotenv\Contract\ValidationRule;

/**
 * Passes a value the given callback accepts, with the message the caller wrote.
 *
 * Preconditions: the callback is pure and returns true for a valid value.
 *
 * Thread-safety: immutable; safe to share between fibers and requests.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\Validation\Rule\CustomRule;
 *
 * $rule = new CustomRule(
 *     static fn(string $value): bool => str_starts_with($value, 'pgsql:'),
 *     '{name} must use pgsql.',
 * );
 *
 * assert($rule->passes('pgsql:host=db;dbname=shop'));
 * assert(!$rule->passes('mysql:host=db'));
 * ```
 *
 * References: ADR-008, SPEC-005. ARFA 1.3 P5: messages name variables, not
 * values.
 *
 * @api
 */
final readonly class CustomRule implements ValidationRule
{
    /** @param \Closure(string): bool $callback */
    public function __construct(
        private \Closure $callback,
        private string $failureMessage = '{name} failed custom validation.',
    ) {}

    #[\Override]
    public function passes(#[\SensitiveParameter] string $value): bool
    {
        return ($this->callback)($value);
    }

    #[\Override]
    public function message(): string
    {
        return $this->failureMessage;
    }
}
