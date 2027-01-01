<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Unit\Core\Schema;

use KaririCode\Dotenv\Core\Schema\SchemaParser;
use KaririCode\Dotenv\Core\Validation\EnvironmentValidator;
use KaririCode\Dotenv\Exception\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The schema file as SPEC-006 reads it, and each directive as it reaches
 * the validator.
 */
final class SchemaDirectivesTest extends TestCase
{
    #[Test]
    public function theFileIsReadSectionBySection(): void
    {
        $schema = new SchemaParser()->parse(<<<'SCHEMA'
            orphan = ignored
              [A]
              required=true
            # note = a comment, not a directive
            ; old = an INI comment
            not a section [B]
            junk without an equals sign
            type = integer
            [C]
            notEmpty = true
            [A]
            min = 1
            SCHEMA);

        self::assertSame(
            [
                'A' => ['required' => 'true', 'type' => 'integer', 'min' => '1'],
                'C' => ['notEmpty' => 'true'],
            ],
            $schema,
        );
    }

    /**
     * A header the parser did not know left its rules to the section above it,
     * where they replaced the real ones.
     *
     * @return iterable<string, array{string, array<string, array<string, string>>}>
     */
    public static function headers(): iterable
    {
        yield 'with a dot' => ['[DB.PORT]', ['DB.PORT' => ['type' => 'string']]];
        yield 'with a hyphen' => ['[DB-PORT]', ['DB-PORT' => ['type' => 'string']]];
        yield 'with spaces inside the brackets' => ['[ DB_PORT ]', ['DB_PORT' => ['type' => 'string']]];
        yield 'with a comment' => ['[DB_PORT] # the database', ['DB_PORT' => ['type' => 'string']]];
        yield 'with an INI comment' => ['[DB_PORT];the database', ['DB_PORT' => ['type' => 'string']]];
    }

    /** @param array<string, array<string, string>> $section */
    #[DataProvider('headers')]
    #[Group('fail-closed')]
    #[Test]
    public function aHeaderNeverLeavesItsRulesToTheSectionAbove(string $header, array $section): void
    {
        $schema = new SchemaParser()->parse("[APP_PORT]\nrequired = true\ntype = integer\n{$header}\ntype = string");

        self::assertSame(['APP_PORT' => ['required' => 'true', 'type' => 'integer'], ...$section], $schema);
    }

    /** @return iterable<string, array{string}> */
    public static function linesThatAreNoHeader(): iterable
    {
        yield 'not closed' => ['[DB_PORT'];
        yield 'empty' => ['[]'];
        yield 'starting with a digit' => ['[1DB]'];
        yield 'with text after it' => ['[DB_PORT] text'];
    }

    /** The rules under it never ran, and nobody was told. */
    #[DataProvider('linesThatAreNoHeader')]
    #[Group('fail-closed')]
    #[Test]
    public function aLineThatIsNoHeaderIsRefused(string $line): void
    {
        $this->expectExceptionObject(ValidationException::schemaHeaderInvalid(4));

        new SchemaParser()->parse("[APP_PORT]\nrequired = true\n\n  {$line}\ntype = integer");
    }

    /** An editor of Windows writes it, and the first section was lost. */
    #[Group('fail-closed')]
    #[Test]
    public function aByteOrderMarkDoesNotHideTheFirstSection(): void
    {
        self::assertSame(['DB_PORT' => ['type' => 'integer']], new SchemaParser()->parse("\u{FEFF}[DB_PORT]\r\ntype = integer\r\n"));
        self::assertSame([], new SchemaParser()->parse("\u{FEFF}"));
    }

    #[Group('fail-closed')]
    #[Test]
    public function aRequiredNameNoFileCanSetIsReported(): void
    {
        self::assertSame(['DB-PORT is required but not defined.'], $this->errorsOf("[DB-PORT]\nrequired = true", []));
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function failingValues(): iterable
    {
        yield 'boolean' => ["type = boolean", 'maybe', ['V must be a boolean (true/false, yes/no, on/off, 1/0).']];
        yield 'numeric' => ["type = numeric", 'abc', ['V must be numeric.']];
        yield 'email' => ["type = email", 'not-an-email', ['V must be a valid email address.']];
        yield 'url' => ["type = url", 'not-a-url', ['V must be a valid URL.']];
        yield 'not empty' => ["notEmpty = true", '   ', ['V must not be empty.']];
        yield 'range' => ["type = integer\nmin = 1\nmax = 10", '11', ['V must be between 1 and 10.']];
        yield 'regex' => ['regex = /\A[a-z]+\z/', 'ABC', ['V must match pattern /\A[a-z]+\z/.']];
    }

    /** @param list<string> $errors */
    #[Test]
    #[DataProvider('failingValues')]
    public function eachDirectiveAddsItsRule(string $directives, string $value, array $errors): void
    {
        self::assertSame($errors, $this->errorsOf("[V]\nrequired = true\n{$directives}", ['V' => $value]));
    }

    #[Test]
    public function directivesAreCaseInsensitiveBooleans(): void
    {
        self::assertSame(['V is required but not defined.'], $this->errorsOf("[V]\nrequired = TRUE", []));
        self::assertSame([], $this->errorsOf("[V]\nnotEmpty = Off", ['V' => '']));
    }

    #[Test]
    public function rulesOfAnOptionalVariableApplyToItAlone(): void
    {
        $schema = "[A]\nrequired = true\n\n[B]\ntype = integer";

        self::assertSame(['B must be an integer.'], $this->errorsOf($schema, ['A' => 'hello', 'B' => 'x']));
        self::assertSame([], $this->errorsOf($schema, ['A' => 'hello']));
        self::assertSame([], $this->errorsOf("[A]\nrequired = true\n\n[B]\nmin = 1\nmax = 10", ['A' => 'hello', 'B' => '5']));
    }

    /**
     * @param array<string, string> $variables
     *
     * @return list<string>
     */
    private function errorsOf(string $schemaText, array $variables): array
    {
        $parser = new SchemaParser();
        $validator = new EnvironmentValidator(static fn(string $name): ?string => $variables[$name] ?? null);
        $parser->applyToValidator($parser->parse($schemaText), $validator);

        try {
            $validator->assert();
        } catch (ValidationException $e) {
            return $e->errors();
        }

        return [];
    }
}
