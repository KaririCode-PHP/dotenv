<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Contract;

/**
 * Single validation rule applied to an environment variable's raw string value.
 *
 * Preconditions: passes() receives the raw string of a variable that is
 * present; message() may use the `{name}` placeholder and never the value.
 *
 * Thread-safety: implementations are stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Contract\ValidationRule;
 * use KaririCode\Dotenv\Core\Validation\EnvironmentValidator;
 * use KaririCode\Dotenv\Exception\ValidationException;
 *
 * $currency = new class implements ValidationRule {
 *     public function passes(string $value): bool
 *     {
 *         return preg_match('/\A[A-Z]{3}\z/', $value) === 1;
 *     }
 *
 *     public function message(): string
 *     {
 *         return '{name} must be an ISO 4217 currency code.';
 *     }
 * };
 *
 * $validator = new EnvironmentValidator(static fn(string $name): string => 'reais');
 * $validator->rule($currency, 'SHOP_CURRENCY');
 *
 * try {
 *     $validator->assert();
 * } catch (ValidationException $e) {
 *     $refused = $e->errors();
 * }
 *
 * assert(isset($refused));
 * assert($refused === ['SHOP_CURRENCY must be an ISO 4217 currency code.']);
 * ```
 *
 * References: ADR-008, SPEC-005. ARFA 1.3 P5: messages name variables, not
 * values.
 *
 * @since   4.1.0
 *
 * @api
 */
interface ValidationRule
{
    /**
     * @return bool True when the value satisfies this rule.
     */
    public function passes(string $value): bool;

    /**
     * Human-readable failure message. The placeholder `{name}` is replaced
     * with the variable name at reporting time.
     */
    public function message(): string;
}
