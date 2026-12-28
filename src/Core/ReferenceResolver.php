<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core;

use KaririCode\Dotenv\Core\Security\Encryptor;

/**
 * Finds the value a `${VAR}` reference stands for while one file is parsed,
 * and records which variables were built from an encrypted one, so that the
 * CLI can mask them.
 *
 * A variable is recorded when any reference in its value, `${VAR:+alternate}`
 * included, read a value stored as `encrypted:` or a recorded variable. A
 * later definition of the same name replaces the record.
 *
 * Preconditions: built for one parse() call; define() runs after the
 * references of that value were resolved, in the order of the file.
 *
 * Thread-safety: mutable; used by the one call that built it.
 *
 * Side effects: resolve() reads $_ENV and $_SERVER; define() changes this
 * object.
 *
 * Example:
 *
 *     $references->define('DB_URL', $references->resolve('DB_PASSWORD') ?? '');
 *     $masked = isset($references->derived['DB_URL']);
 *
 * References: SPEC-002 §6, SPEC-004 §7, SPEC-008 §4.1.
 *
 * @internal Shared by DotenvParser and Dotenv for one file.
 */
final class ReferenceResolver
{
    /** @var array<string, string> Variables of the file defined so far, as stored. */
    public private(set) array $variables = [];

    /** @var array<string, true> Names in $variables whose value was built from an encrypted one. */
    public private(set) array $derived = [];

    /** Whether a reference resolved since the last define() read an encrypted value. */
    private bool $readEncrypted = false;

    /**
     * @param array<string, true> $inheritedSecrets Names in the context's inherited values that are encrypted in
     *                                              their file or were built from an encrypted value.
     */
    public function __construct(
        private readonly InterpolationContext $context,
        private readonly array $inheritedSecrets = [],
    ) {}

    /** Stores a parsed variable, together with whether its references read an encrypted value. */
    public function define(string $name, string $value): void
    {
        $this->variables[$name] = $value;
        unset($this->derived[$name]);

        if ($this->readEncrypted) {
            $this->derived[$name] = true;
        }

        $this->readEncrypted = false;
    }

    /** The value of a reference, in the order InterpolationContext documents; null when it is not set. */
    public function resolve(string $name): ?string
    {
        if (isset($this->context->locked[$name])) {
            return $this->context->locked[$name];
        }

        if (isset($this->variables[$name])) {
            return $this->sameFileValue($name, $this->variables[$name]);
        }

        if (isset($this->context->inherited[$name])) {
            $this->readEncrypted = $this->readEncrypted || isset($this->inheritedSecrets[$name]);

            return $this->context->inherited[$name];
        }

        $env = $_ENV[$name] ?? $_SERVER[$name] ?? null;

        return is_string($env) ? $env : null;
    }

    private function sameFileValue(string $name, string $value): string
    {
        $this->readEncrypted = $this->readEncrypted || isset($this->derived[$name]) || Encryptor::isEncrypted($value);

        return $this->context->valueFilter !== null ? ($this->context->valueFilter)($value) : $value;
    }
}
