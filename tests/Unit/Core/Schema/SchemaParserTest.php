<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Unit\Core\Schema;

use KaririCode\Dotenv\Exception\ValidationException;
use KaririCode\Dotenv\Core\Schema\SchemaParser;
use KaririCode\Dotenv\Core\Validation\EnvironmentValidator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SchemaParserTest extends TestCase
{
    private SchemaParser $parser;

    protected function setUp(): void
    {
        $this->parser = new SchemaParser();
    }

    // ── Parsing ──────────────────────────────────────────────────────────

    #[Test]
    public function parsesBasicSchema(): void
    {
        $content = <<<'SCHEMA'
            [DB_HOST]
            required = true
            type = string
            notEmpty = true

            [DB_PORT]
            required = true
            type = integer
            min = 1
            max = 65535
            SCHEMA;

        $schema = $this->parser->parse($content);

        self::assertArrayHasKey('DB_HOST', $schema);
        self::assertArrayHasKey('DB_PORT', $schema);
        self::assertSame('true', $schema['DB_HOST']['required']);
        self::assertSame('string', $schema['DB_HOST']['type']);
        self::assertSame('true', $schema['DB_HOST']['notEmpty']);
        self::assertSame('integer', $schema['DB_PORT']['type']);
        self::assertSame('1', $schema['DB_PORT']['min']);
        self::assertSame('65535', $schema['DB_PORT']['max']);
    }

    #[Test]
    public function skipsCommentsAndEmptyLines(): void
    {
        $content = <<<'SCHEMA'
            # This is a header comment
            ; INI-style comment

            [APP_ENV]
            required = true
            allowed = local, staging, production
            SCHEMA;

        $schema = $this->parser->parse($content);

        self::assertCount(1, $schema);
        self::assertArrayHasKey('APP_ENV', $schema);
    }

    #[Test]
    public function parsesAllowedValues(): void
    {
        $content = <<<'SCHEMA'
            [APP_ENV]
            allowed = local, staging, production
            SCHEMA;

        $schema = $this->parser->parse($content);

        self::assertSame('local, staging, production', $schema['APP_ENV']['allowed']);
    }

    #[Test]
    public function parsesRegexDirective(): void
    {
        $content = <<<'SCHEMA'
            [API_KEY]
            regex = /^[a-f0-9]{32}$/
            SCHEMA;

        $schema = $this->parser->parse($content);

        self::assertSame('/^[a-f0-9]{32}$/', $schema['API_KEY']['regex']);
    }

    // ── Validator Application ────────────────────────────────────────────

    #[Test]
    public function applyToValidatorPassesWithValidData(): void
    {
        $schema = $this->parser->parse(<<<'SCHEMA'
            [DB_HOST]
            required = true
            notEmpty = true

            [DB_PORT]
            required = true
            type = integer
            min = 1
            max = 65535
            SCHEMA);

        $variables = ['DB_HOST' => 'localhost', 'DB_PORT' => '5432'];

        $validator = new EnvironmentValidator(
            fn(string $name): ?string => $variables[$name] ?? null,
        );

        $this->parser->applyToValidator($schema, $validator);
        $validator->assert();

        $this->addToAssertionCount(1); // no exception: the variables are valid
    }

    #[Group('fail-closed')]
    #[Test]
    public function applyToValidatorFailsOnMissingRequired(): void
    {
        $schema = $this->parser->parse(<<<'SCHEMA'
            [DB_HOST]
            required = true
            SCHEMA);

        $validator = new EnvironmentValidator(
            fn(string $name): ?string => null,
        );

        $this->parser->applyToValidator($schema, $validator);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('DB_HOST');

        $validator->assert();
    }

    #[Group('fail-closed')]
    #[Test]
    public function applyToValidatorFailsOnInvalidType(): void
    {
        $schema = $this->parser->parse(<<<'SCHEMA'
            [DB_PORT]
            required = true
            type = integer
            SCHEMA);

        $variables = ['DB_PORT' => 'not-a-number'];

        $validator = new EnvironmentValidator(
            fn(string $name): ?string => $variables[$name] ?? null,
        );

        $this->parser->applyToValidator($schema, $validator);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('must be an integer');

        $validator->assert();
    }

    #[Test]
    public function applyToValidatorWithAllowedValues(): void
    {
        $schema = $this->parser->parse(<<<'SCHEMA'
            [APP_ENV]
            required = true
            allowed = local, staging, production
            SCHEMA);

        $variables = ['APP_ENV' => 'invalid'];

        $validator = new EnvironmentValidator(
            fn(string $name): ?string => $variables[$name] ?? null,
        );

        $this->parser->applyToValidator($schema, $validator);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('must be one of');

        $validator->assert();
    }

    #[Test]
    public function applyToValidatorSkipsOptionalMissing(): void
    {
        $schema = $this->parser->parse(<<<'SCHEMA'
            [OPTIONAL_VAR]
            required = false
            type = integer
            SCHEMA);

        $validator = new EnvironmentValidator(
            fn(string $name): ?string => null,
        );

        $this->parser->applyToValidator($schema, $validator);
        $validator->assert();

        $this->addToAssertionCount(1); // no exception: the variables are valid
    }

    #[Group('fail-closed')]
    #[Test]
    public function unknownTypeThrows(): void
    {
        $schema = $this->parser->parse(<<<'SCHEMA'
            [VAR]
            type = uuid
            SCHEMA);

        $validator = new EnvironmentValidator(
            fn(string $name): string => 'test',
        );

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('"VAR" has a type the schema does not know.');

        $this->parser->applyToValidator($schema, $validator);
    }
}
