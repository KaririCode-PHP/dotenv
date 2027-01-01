<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core;

use KaririCode\Dotenv\Exception\ParseException;

/**
 * Parses .env file content into key-value string pairs.
 *
 * Supported syntax (superset of POSIX shell variable assignment):
 *
 *   - Empty lines and lines starting with # are ignored.
 *   - `export` prefix is silently stripped.
 *   - Unquoted, single-quoted, and double-quoted values.
 *   - Double-quoted values support escape sequences: \n, \r, \t, \\, \", \$.
 *     `\$` yields a literal dollar sign that is never interpolated.
 *   - Single-quoted values are literal (no escapes, no interpolation).
 *   - Variable interpolation in unquoted and double-quoted values:
 *     ${VAR}, ${VAR:-default}, ${VAR:+alternate} and $VAR.
 *   - Inline comments: `VALUE # comment` (only outside quotes).
 *   - Multiline double-quoted values (embedded newlines).
 *
 * Interpolation is a single pass: text produced by a substitution is never
 * scanned again, so a referenced value containing `$` is inserted verbatim,
 * and `default`/`alternate` operands are literal text.
 *
 * ARFA 1.3 P1: The parser produces immutable string pairs — no mutation after parse.
 * ARFA 1.3 P4: Protocol-agnostic — works with any input stream providing raw .env content.
 *
 * Preconditions: the content is UTF-8 text; references resolve through the
 * given InterpolationContext and the lines parsed so far.
 *
 * Thread-safety: stateless; one instance serves every caller.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\DotenvParser;
 *
 * $content = <<<'ENV'
 *     SHOP_HOST=shop.example.com
 *     SHOP_URL="https://${SHOP_HOST}/checkout"   # expanded
 *     ENV;
 *
 * $variables = new DotenvParser()->parse($content);
 *
 * assert($variables['SHOP_URL'] === 'https://shop.example.com/checkout');
 * ```
 *
 * References: SPEC-002. ARFA 1.3 P4: any string content, no I/O.
 *
 * @since   4.0.0 ARFA 1.3
 *
 * @api
 */
final readonly class DotenvParser
{
    private const string VARIABLE_NAME_PATTERN = '/\A[A-Za-z_][A-Za-z0-9_.]*\z/';
    private const string STRICT_NAME_PATTERN = '/\A[A-Z][A-Z0-9_]*\z/';

    /** `${NAME}`, `${NAME:-default}`, `${NAME:+alternate}` or bare `$NAME` — matched in one pass. */
    private const string REFERENCE_PATTERN
        = '/\$\{(?<name>[A-Za-z_][A-Za-z0-9_]*)(?:(?<op>:[-+])(?<operand>[^}]*))?\}|\$(?<bare>[A-Za-z_][A-Za-z0-9_]*)/';

    /**
     * Parses raw .env content into an ordered map of name → raw value.
     *
     * @return array<string, string> Variable name → value after quote handling and interpolation.
     *
     * @throws ParseException On syntax errors (invalid name, unterminated quote).
     */
    public function parse(
        #[\SensitiveParameter]
        string $content,
        string $filePath = '.env',
        bool $strictNames = false,
        #[\SensitiveParameter]
        InterpolationContext $context = new InterpolationContext(),
    ): array {
        return $this->parseWith(content: $content, filePath: $filePath, strictNames: $strictNames, references: new ReferenceResolver($context));
    }

    /**
     * parse(), with the references resolved by the caller's resolver, which
     * afterwards tells what each variable was built from.
     *
     * @internal Dotenv needs the resolver's record; other callers use parse().
     *
     * @return array<string, string> Variable name → value after quote handling and interpolation.
     *
     * @throws ParseException On syntax errors (invalid name, unterminated quote).
     */
    public function parseWith(#[\SensitiveParameter] string $content, string $filePath, bool $strictNames, #[\SensitiveParameter] ReferenceResolver $references): array
    {
        $lines = $this->normalizeLines($content);
        $escapedDollar = $this->escapedDollarToken($content);

        $values = new ValueContext(
            lines: $lines,
            filePath: $filePath,
            escapedDollar: $escapedDollar,
            expander: fn(#[\SensitiveParameter] string $value): string => str_replace(
                search: $escapedDollar,
                replace: '$',
                subject: $this->expandReferences($value, $references),
            ),
        );

        $lineCount = count($lines);
        $lineNumber = 0;

        while ($lineNumber < $lineCount) {
            $line = $lines[$lineNumber];
            // Increment first: $lineNumber becomes 1-indexed (for error messages) and
            // simultaneously equals the 0-indexed position of the next line (for multiline
            // continuation in parseDoubleQuoted). This dual purpose is intentional.
            ++$lineNumber;

            $trimmed = trim($line);

            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            if (str_starts_with($trimmed, 'export ')) {
                $trimmed = ltrim(substr($trimmed, 7));
            }

            $equalsPos = strpos($trimmed, '=');

            if ($equalsPos === false) {
                // Bare variable name without value — treat as empty string
                $name = $trimmed;
                $rawValue = '';
            } else {
                $name = rtrim(substr(string: $trimmed, offset: 0, length: $equalsPos));
                $rawValue = $this->valueText(substr($trimmed, $equalsPos + 1));
            }

            $namePattern = $strictNames ? self::STRICT_NAME_PATTERN : self::VARIABLE_NAME_PATTERN;

            if (preg_match($namePattern, $name) !== 1) {
                throw ParseException::variableNameInvalid(lineNumber: $lineNumber, filePath: $filePath, strict: $strictNames);
            }

            [$parsedValue, $consumed] = $this->parseValue(rawValue: $rawValue, currentLine: $lineNumber, values: $values);
            $lineNumber += $consumed;

            $references->define($name, $parsedValue);
        }

        return $references->variables;
    }

    // ── Value Parsing ────────────────────────────────────────────────────

    /** The text after `=` without leading whitespace; empty when only a comment follows (SPEC-002 §7). */
    private function valueText(#[\SensitiveParameter] string $afterEquals): string
    {
        return preg_match('/\A\s+#/', $afterEquals) === 1 ? '' : ltrim($afterEquals);
    }

    /**
     * Parses the value portion of a KEY=VALUE line.
     *
     * @param int<0, max> $currentLine 1-based number of the line, which is also the index of the next one.
     *
     * @return array{0: string, 1: int<0, max>} Tuple of [parsed value, additional lines consumed].
     */
    private function parseValue(#[\SensitiveParameter] string $rawValue, int $currentLine, #[\SensitiveParameter] ValueContext $values): array
    {
        if ($rawValue === '') {
            return ['', 0];
        }

        if ($rawValue[0] === '"') {
            return $this->parseDoubleQuoted(rawValue: $rawValue, currentLine: $currentLine, values: $values);
        }

        if ($rawValue[0] === "'") {
            return $this->parseSingleQuoted(rawValue: $rawValue, currentLine: $currentLine, filePath: $values->filePath);
        }

        return [$this->parseUnquoted($rawValue, $values), 0];
    }

    /**
     * A double-quoted value, which may continue onto the following lines
     * until an unescaped quote closes it.
     *
     * @param int<0, max> $currentLine
     *
     * @return array{0: string, 1: int<0, max>}
     */
    private function parseDoubleQuoted(#[\SensitiveParameter] string $rawValue, int $currentLine, #[\SensitiveParameter] ValueContext $values): array
    {
        $segment = substr($rawValue, 1);
        $result = '';
        $extraLines = 0;

        while (true) {
            [$decoded, $closed] = $this->decodeDoubleQuoted($segment, $values->escapedDollar);
            $result .= $decoded;

            if ($closed) {
                return [$values->expand($result), $extraLines];
            }

            $nextLineIndex = $currentLine + $extraLines;

            if ($nextLineIndex >= count($values->lines)) {
                throw ParseException::unterminatedQuote($currentLine, $values->filePath);
            }

            $result .= "\n";
            $segment = $values->lines[$nextLineIndex];
            ++$extraLines;
        }
    }

    /**
     * Decodes one line of a double-quoted value, up to its closing quote.
     *
     * @return array{0: string, 1: bool} The decoded text, and whether the quote closed on this line.
     */
    private function decodeDoubleQuoted(#[\SensitiveParameter] string $segment, string $escapedDollar): array
    {
        $result = '';
        $length = strlen($segment);

        for ($i = 0; $i < $length; ++$i) {
            $char = $segment[$i];

            if ($char === '"') {
                return [$result, true];
            }

            if ($char === '\\' && $i + 1 < $length) {
                $result .= match ($segment[++$i]) {
                    'n' => "\n",
                    'r' => "\r",
                    't' => "\t",
                    '"' => '"',
                    '\\' => '\\',
                    '$' => $escapedDollar,
                    default => '\\' . $segment[$i],
                };

                continue;
            }

            $result .= $char;
        }

        return [$result, false];
    }

    /**
     * @return array{0: string, 1: 0}
     */
    private function parseSingleQuoted(#[\SensitiveParameter] string $rawValue, int $currentLine, string $filePath): array
    {
        $closingPos = strpos(haystack: $rawValue, needle: "'", offset: 1);

        if ($closingPos === false) {
            throw ParseException::unterminatedQuote($currentLine, $filePath);
        }

        return [substr(string: $rawValue, offset: 1, length: $closingPos - 1), 0];
    }

    private function parseUnquoted(#[\SensitiveParameter] string $rawValue, #[\SensitiveParameter] ValueContext $values): string
    {
        // Strip inline comment: `#` preceded by whitespace
        // The line is trimmed and the pattern takes the whitespace before
        // the `#`, so nothing is left to trim.
        return $values->expand(preg_replace(pattern: '/\s+#.*\z/', replacement: '', subject: $rawValue) ?? $rawValue);
    }

    // ── Variable Expansion ───────────────────────────────────────────────

    /**
     * Expands every reference in a single pass (see InterpolationContext
     * for the resolution order). Substituted text is not rescanned.
     */
    private function expandReferences(#[\SensitiveParameter] string $value, #[\SensitiveParameter] ReferenceResolver $references): string
    {
        if (!str_contains($value, '$')) {
            return $value;
        }

        return preg_replace_callback(
            pattern: self::REFERENCE_PATTERN,
            /** @param array<array-key, string|null> $matches unmatched groups are null (PREG_UNMATCHED_AS_NULL) */
            callback: static function (#[\SensitiveParameter] array $matches) use ($references): string {
                if ($matches['bare'] !== null) {
                    return $references->resolve($matches['bare']) ?? '';
                }

                $resolved = $references->resolve((string) $matches['name']);
                $isSet = $resolved !== null && $resolved !== '';
                $operand = (string) $matches['operand'];

                return match ($matches['op']) {
                    ':+' => $isSet ? $operand : '',
                    ':-' => $isSet ? $resolved : $operand,
                    default => $resolved ?? '',
                };
            },
            subject: $value,
            flags: PREG_UNMATCHED_AS_NULL,
        ) ?? $value;
    }

    /**
     * Placeholder for `\$` inside double quotes. It must not occur in the
     * content, otherwise literal text could be turned into a dollar sign.
     */
    private function escapedDollarToken(#[\SensitiveParameter] string $content): string
    {
        $token = "\0kc-dollar\0";
        $suffix = 0;

        while (str_contains($content, $token)) {
            $token = "\0kc-dollar-" . ++$suffix . "\0";
        }

        return $token;
    }

    // ── Line Normalization ───────────────────────────────────────────────

    /**
     * Splits content into lines, normalizing line endings (CRLF / CR → LF).
     *
     * @return list<string>
     */
    private function normalizeLines(#[\SensitiveParameter] string $content): array
    {
        return explode("\n", str_replace(search: ["\r\n", "\r"], replace: "\n", subject: $content));
    }
}
