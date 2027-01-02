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
 * later definition of the same name replaces the record. A value read from the
 * process is recorded by its name: only when every file was read is it known
 * whether one of them stores that name encrypted.
 *
 * Preconditions: built for one parse() call; define() runs after the
 * references of that value were resolved, in the order of the file.
 *
 * Thread-safety: mutable; used by the one call that built it.
 *
 * Side effects: resolve() reads the process; define() changes this object.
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

    /** @var array<string, true> Names that the file defined at least once with an encrypted value, or from one. */
    public private(set) array $everEncrypted = [];

    /** @var array<string, array<string, true>> Names in $variables => the process variables their value was read from. */
    public private(set) array $readFromProcess = [];

    /** @var array<string, array<string, true>> The same record for every definition of the name, not only the last. */
    public private(set) array $everReadFromProcess = [];

    /** @var array<string, true> The process variables read since the last define(). */
    private array $processNames = [];

    /** Whether a reference resolved since the last define() read an encrypted value. */
    private bool $readEncrypted = false;

    /**
     * @param array<string, true> $inheritedSecrets Names in the context's inherited values that are encrypted in
     *                                              their file or were built from an encrypted value.
     * @param array<string, array<string, true>> $inheritedFromProcess The same record as $readFromProcess, for the
     *                                                                 context's inherited values.
     * @param Encryptor|null $encryptor Opens the encrypted values of the same file, which references see decrypted.
     */
    public function __construct(
        #[\SensitiveParameter]
        private readonly InterpolationContext $context,
        private readonly array $inheritedSecrets = [],
        private readonly array $inheritedFromProcess = [],
        #[\SensitiveParameter]
        private readonly ?Encryptor $encryptor = null,
    ) {}

    /** Stores a parsed variable, together with whether its references read an encrypted value. */
    public function define(string $name, #[\SensitiveParameter] string $value): void
    {
        $this->variables[$name] = $value;
        $this->readFromProcess[$name] = $this->processNames;
        $this->everReadFromProcess[$name] = ($this->everReadFromProcess[$name] ?? []) + $this->processNames;
        unset($this->derived[$name]);

        if ($this->readEncrypted) {
            $this->derived[$name] = true;
        }

        if ($this->readEncrypted || Encryptor::isEncrypted($value)) {
            $this->everEncrypted[$name] = true;
        }

        $this->readEncrypted = false;
        $this->processNames = [];
    }

    /** The value of a reference, in the order InterpolationContext documents; null when it is not set. */
    public function resolve(string $name): ?string
    {
        if (isset($this->context->locked[$name])) {
            $this->processNames[$name] = true;

            return $this->context->locked[$name];
        }

        if (isset($this->variables[$name])) {
            return $this->sameFileValue($name, $this->variables[$name]);
        }

        if (isset($this->context->inherited[$name])) {
            $this->readEncrypted = $this->readEncrypted || isset($this->inheritedSecrets[$name]);
            $this->processNames += $this->inheritedFromProcess[$name] ?? [];

            return $this->context->inherited[$name];
        }

        /** @var mixed $value a superglobal may hold any value; Psalm reports MixedAssignment for any mixed value (E-077). */
        $value = new ProcessEnvironment()->superglobal($name);

        if (!is_string($value)) {
            return null;
        }

        $this->processNames[$name] = true;

        return $value;
    }

    private function sameFileValue(string $name, #[\SensitiveParameter] string $value): string
    {
        $this->processNames += $this->readFromProcess[$name];
        $this->readEncrypted = $this->readEncrypted || isset($this->derived[$name]) || Encryptor::isEncrypted($value);

        $plain = $this->encryptor === null ? $value : $this->encryptor->decrypt($value, $name);

        return $this->context->valueFilter !== null ? ($this->context->valueFilter)($plain) : $plain;
    }
}
