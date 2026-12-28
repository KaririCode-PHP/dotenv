<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Contract;

/**
 * Converts a raw environment variable string into a typed PHP value.
 *
 * Each caster is responsible for exactly one ValueType.
 * Casters must be deterministic: same input → same output.
 *
 * Preconditions: called only with values its detector accepted; an
 * implementation is deterministic and keeps no state.
 *
 * Thread-safety: implementations are stateless.
 *
 * Side effects: none in the built-in casters; an implementation must add
 * none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Contract\TypeCaster;
 * use KaririCode\Dotenv\Core\Type\TypeSystem;
 * use KaririCode\Dotenv\Enum\ValueType;
 *
 * $cents = new class implements TypeCaster {
 *     public function cast(string $value): int
 *     {
 *         return (int) round((float) $value * 100);
 *     }
 * };
 *
 * $types = new TypeSystem();
 * $types->addCaster(ValueType::Float, $cents);
 *
 * assert($types->resolve('19.90') === 1990);
 * ```
 *
 * References: ADR-003, SPEC-003. ARFA 1.3 P1: pure conversion.
 *
 * @since   4.0.0 ARFA 1.3
 *
 * @api
 */
interface TypeCaster
{
    /** Casts the raw string value into the appropriate PHP type. */
    public function cast(string $value): mixed;
}
