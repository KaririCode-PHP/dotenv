<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Schema;

use KaririCode\Dotenv\Exception\ValidationException;
use KaririCode\Dotenv\Core\Validation\EnvironmentValidator;

/**
 * Parses `.env.schema` files and applies declarative validation rules.
 *
 * Schema format (INI-like):
 *
 * ```ini
 * [DB_HOST]
 * required = true
 * type = string
 * notEmpty = true
 *
 * [DB_PORT]
 * required = true
 * type = integer
 * min = 1
 * max = 65535
 * default = 5432
 *
 * [APP_ENV]
 * required = true
 * allowed = local, staging, production
 *
 * [API_KEY]
 * regex = /^[a-f0-9]{32}$/
 * ```
 *
 * Supported directives:
 * - `required = true|false`
 * - `type = string|integer|boolean|numeric|email|url`
 * - `notEmpty = true`
 * - `min = N` and `max = N` (closed numeric range; with only one of the two, no
 *   range is checked)
 * - `allowed = val1, val2, val3`
 * - `regex = /pattern/`
 * - `default = value` (informational — actual default injection is out of scope)
 *
 * Preconditions: the schema is INI-like text with one section per variable;
 * unknown directives are ignored, unknown types are rejected when applied. A
 * line that starts with `[` always ends the section above it; when it is not a
 * valid header, the directives after it are ignored.
 *
 * Thread-safety: stateless; one instance serves every caller.
 *
 * Side effects: applyToValidator() adds rules to the validator it receives.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\Schema\SchemaParser;
 * use KaririCode\Dotenv\Core\Validation\EnvironmentValidator;
 * use KaririCode\Dotenv\Exception\ValidationException;
 *
 * $schema = <<<'SCHEMA'
 *     [DB_PORT]
 *     required = true
 *     type = integer
 *     min = 1
 *     max = 65535
 *     SCHEMA;
 *
 * $validator = new EnvironmentValidator(static fn(string $name): string => '70000');
 * $parser = new SchemaParser();
 * $parser->applyToValidator($parser->parse($schema), $validator);
 *
 * try {
 *     $validator->assert();
 * } catch (ValidationException $e) {
 *     $refused = $e->errors();
 * }
 *
 * assert(isset($refused));
 * assert($refused === ['DB_PORT must be between 1 and 65535.']);
 * ```
 *
 * References: SPEC-006, ADR-008. ARFA 1.3 P5: every rule reported in one
 * pass.
 *
 * @since   4.4.0
 *
 * @api
 */
final readonly class SchemaParser
{
    private const string BYTE_ORDER_MARK = "\u{FEFF}";

    /** `[NAME]`, with an optional comment after it. */
    private const string HEADER_PATTERN = '/\A\[\s*([A-Za-z_][^\]\s]*)\s*\]\s*(?:[#;].*)?\z/';

    /**
     * Parses a schema file and returns structured rules per variable.
     *
     * @return array<string, array<string, string>> Variable name → directive → value.
     *
     * @throws ValidationException When a line starts with `[` and is no valid header: its rules would never run.
     */
    public function parse(string $content): array
    {
        $schema = [];
        $currentSection = null;

        if (str_starts_with($content, self::BYTE_ORDER_MARK)) {
            $content = substr($content, strlen(self::BYTE_ORDER_MARK));
        }

        foreach (explode("\n", $content) as $index => $line) {
            $line = trim($line);

            // Skip empty lines and comments
            if ($line === '' || $line[0] === '#' || $line[0] === ';') {
                continue;
            }

            // Section header: [VAR_NAME]
            if ($line[0] === '[') {
                $currentSection = preg_match(pattern: self::HEADER_PATTERN, subject: $line, matches: $matches) === 1
                    ? $matches[1]
                    : throw ValidationException::schemaHeaderInvalid($index + 1);
                $schema += [$currentSection => []];

                continue;
            }

            // Directive: key = value
            $eqPos = strpos($line, '=');

            if ($currentSection !== null && $eqPos !== false) {
                $key = trim(substr(string: $line, offset: 0, length: $eqPos));
                $value = trim(substr($line, $eqPos + 1));
                $schema[$currentSection][$key] = $value;
            }
        }

        return $schema;
    }

    /**
     * Applies parsed schema rules to an EnvironmentValidator.
     *
     * @param array<string, array<string, string>> $schema
     */
    public function applyToValidator(
        array $schema,
        EnvironmentValidator $validator,
    ): void {
        foreach ($schema as $variableName => $directives) {
            $this->applyVariable(name: $variableName, directives: $directives, validator: $validator);
        }
    }

    /**
     * @param array<string, string> $directives
     *
     * @throws ValidationException When the type is unknown.
     */
    private function applyVariable(string $name, array $directives, EnvironmentValidator $validator): void
    {
        if ($this->boolDirective($directives, 'required')) {
            $validator->required($name);
        } else {
            $validator->ifPresent($name);
        }

        if ($this->boolDirective($directives, 'notEmpty')) {
            $validator->notEmpty($name);
        }

        $this->applyType(name: $name, type: $directives['type'] ?? 'string', validator: $validator);

        if (isset($directives['min'], $directives['max'])) {
            $validator->between((float) $directives['min'], (float) $directives['max']);
        }

        if (isset($directives['allowed'])) {
            $validator->allowedValues($name, array_map(trim(...), explode(',', $directives['allowed'])));
        }

        if (isset($directives['regex'])) {
            $validator->matchesRegex($name, $directives['regex']);
        }
    }

    /**
     * @throws ValidationException When the type is unknown.
     */
    private function applyType(string $name, string $type, EnvironmentValidator $validator): void
    {
        match ($type) {
            'integer' => $validator->integer($name),
            'boolean' => $validator->boolean($name),
            'numeric' => $validator->numeric($name),
            'email' => $validator->email($name),
            'url' => $validator->url($name),
            'string' => null, // no rule beyond presence
            default => throw ValidationException::unknownSchemaType($name),
        };
    }

    /**
     * @param array<string, string> $directives
     */
    private function boolDirective(array $directives, string $key): bool
    {
        $value = $directives[$key] ?? 'false';

        return in_array(needle: strtolower($value), haystack: ['true', '1', 'yes', 'on'], strict: true);
    }
}
