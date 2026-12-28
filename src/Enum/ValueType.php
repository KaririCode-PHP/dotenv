<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Enum;

/**
 * Discriminates the semantic type of an environment variable value.
 *
 * Detection order matters: detectors run from highest to lowest priority.
 * The first detector that matches wins. Default priority order:
 *
 *   Null (200) → Boolean (190) → Integer (180) → Float (170)
 *   → Json (160) → Array (150) → String (fallback)
 *
 * ARFA 1.3 P1: Each case is an immutable identity — no backing value needed.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\Type\TypeSystem;
 * use KaririCode\Dotenv\Enum\ValueType;
 *
 * $types = new TypeSystem();
 *
 * assert($types->detect('5432') === ValueType::Integer);
 * assert($types->cast('yes', ValueType::Boolean) === true);
 * ```
 *
 * References: ADR-003, SPEC-003. ARFA 1.3 P1 and E-003: a pure enum.
 *
 * @since   4.0.0 ARFA 1.3
 *
 * @api
 */
enum ValueType
{
    case String;
    case Integer;
    case Float;
    case Boolean;
    case Null;
    case Json;
    case Array;
}
