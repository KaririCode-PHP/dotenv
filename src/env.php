<?php

declare(strict_types=1);

namespace KaririCode\Dotenv;

use KaririCode\Dotenv\Core\ProcessEnvironment;
use KaririCode\Dotenv\Core\Type\TypeSystem;

/**
 * Retrieves an environment variable with automatic type casting.
 *
 * Resolution order: $_ENV → $_SERVER → getenv() → $default. A name that starts
 * with `HTTP_` is also the name of a request header in $_SERVER, so its value
 * comes from $_ENV or from the process itself, never from the request.
 *
 * The value is cast through the default TypeSystem pipeline,
 * so "true" → bool, "42" → int, "{...}" → array, etc. Each call builds
 * its own TypeSystem, so no state outlives it (ADR-009); code that reads
 * many values should use Dotenv::get().
 *
 * @param non-empty-string $key Variable name.
 * @param mixed $default Fallback when the variable is not defined.
 *
 * @return mixed Typed value, or $default if not found.
 */
function env(string $key, mixed $default = null): mixed
{
    /** @var mixed $value a superglobal may hold any value; Psalm reports MixedAssignment for any mixed value (E-077). */
    $value = (new ProcessEnvironment())->value($key);

    if ($value === null) {
        return $default;
    }

    if (!is_string($value)) {
        return $value;
    }

    return (new TypeSystem())->resolve($value);
}
