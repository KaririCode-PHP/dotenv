<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core;

/**
 * Reads the variables of the process, and keeps the headers of a request out of
 * them: PHP stores the header "Proxy" in `$_SERVER` as `HTTP_PROXY`, so a client
 * could set a variable of the application.
 *
 * A name that starts with `HTTP_` is a variable only when the process itself
 * holds it, or when code such as a .env loader wrote it in `$_ENV`. It never
 * comes from `$_SERVER`, nor from the headers that PHP-FPM copies into `$_ENV`.
 * Under plain CGI (not FastCGI) the headers are the process environment, and
 * there no name of this kind is safe.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable; reads the process on every call and keeps nothing.
 *
 * Side effects: none; it never writes the environment.
 *
 * Example:
 *
 *     $process = new ProcessEnvironment();
 *     $isDefined = $process->value('DB_HOST') !== null;
 *
 * References: ADR-006, SPEC-002 §6.1. RFC 3875 §4.1.18 (the names of headers).
 *
 * @internal Shared by Dotenv, ReferenceResolver and env().
 */
final readonly class ProcessEnvironment
{
    private const string HEADER_PREFIX = 'HTTP_';

    /** The value in $_ENV, then in $_SERVER, then of getenv(); null when none of them has the name. */
    public function value(string $name): mixed
    {
        /** @var mixed $value a superglobal may hold any value; Psalm reports MixedAssignment for any mixed value (E-077). */
        $value = $this->superglobal($name);

        if ($value !== null || str_starts_with($name, self::HEADER_PREFIX)) {
            return $value;
        }

        $value = getenv($name);

        return $value === false ? null : $value;
    }

    /** The value in $_ENV, then in $_SERVER; for the name of a header, the one that no header supplied. */
    public function superglobal(string $name): mixed
    {
        return str_starts_with($name, self::HEADER_PREFIX)
            ? $this->besideTheHeader($name, getenv())
            : $_ENV[$name] ?? $_SERVER[$name] ?? null;
    }

    /**
     * Every variable whose value is a string, with the precedence of value().
     *
     * @return array<string, string>
     */
    public function strings(): array
    {
        $listed = getenv();
        $strings = [];

        foreach ([$listed, $_SERVER, $_ENV] as $source) {
            /**
             * Psalm's stubs give getenv(), $_SERVER and $_ENV string keys, but PHP
             * turns a numeric name into an integer key, which the check below
             * needs to see (E-077).
             *
             * @var array-key $name
             * @var mixed $value
             */
            foreach ($source as $name => $value) {
                if (is_string($name) && str_starts_with($name, self::HEADER_PREFIX)) {
                    /** @var mixed $value the reason of the first @var above (E-077). */
                    $value = $this->besideTheHeader($name, $listed);
                }

                if (is_string($name) && is_string($value)) {
                    $strings[$name] = $value;
                }
            }
        }

        return $strings;
    }

    /**
     * The value of a name that a header may have, without the header.
     *
     * getenv() with true asks the process alone. PHP-FPM lists the headers among
     * the variables, under the names it gives them in $_ENV ("." as "_"), but
     * whole: in $_ENV a header ends at a NUL byte and has passed filter.default.
     * So an entry of $_ENV that equals the header is refused, whoever wrote it,
     * and so is every entry beside a header that a filter may have changed. Any
     * other entry is what a .env loader wrote.
     *
     * @param array<string, string> $listed What getenv() gives without a name.
     */
    private function besideTheHeader(string $name, array $listed): mixed
    {
        $own = getenv($name, true);
        $header = $listed[$name] ?? $own;
        /** @var mixed $entry code may write any value in $_ENV; Psalm reports MixedAssignment for any mixed value (E-077). */
        $entry = $_ENV[$name] ?? null;

        if (is_string($header) && $header !== $own && ($this->headersAreFiltered() || $entry === explode("\0", $header)[0])) {
            $entry = null;
        }

        return $entry ?? ($own === false ? null : $own);
    }

    private function headersAreFiltered(): bool
    {
        return !in_array(needle: ini_get('filter.default'), haystack: [false, '', 'unsafe_raw'], strict: true);
    }
}
