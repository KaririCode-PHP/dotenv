<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Unit\Core\Validation;

use KaririCode\Dotenv\Exception\ConfigurationException;
use KaririCode\Dotenv\Exception\ValidationException;
use KaririCode\Dotenv\Core\Validation\EnvironmentValidator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EnvironmentValidatorTest extends TestCase
{
    /** @param array<string, string> $variables */
    private function makeValidator(array $variables): EnvironmentValidator
    {
        return new EnvironmentValidator(
            fn(string $name): ?string => $variables[$name] ?? null,
        );
    }

    // ── Required ─────────────────────────────────────────────────────────

    #[Test]
    public function requiredPassesWhenPresent(): void
    {
        $v = $this->makeValidator(['DB_HOST' => 'localhost']);
        $v->required('DB_HOST')->assert();
        $this->addToAssertionCount(1); // no exception: the variables are valid
    }

    #[Test]
    public function requiredFailsWhenMissing(): void
    {
        $v = $this->makeValidator([]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('DB_HOST is required');

        $v->required('DB_HOST')->assert();
    }

    #[Test]
    public function multipleRequiredReportsAll(): void
    {
        $v = $this->makeValidator(['DB_HOST' => 'localhost']);

        try {
            $v->required('DB_HOST', 'DB_PORT', 'DB_NAME')->assert();
            self::fail('Expected ValidationException');
        } catch (ValidationException $e) {
            self::assertCount(2, $e->errors());
            self::assertStringContainsString('DB_PORT', $e->getMessage());
            self::assertStringContainsString('DB_NAME', $e->getMessage());
        }
    }

    // ── NotEmpty ─────────────────────────────────────────────────────────

    #[Test]
    public function notEmptyPasses(): void
    {
        $v = $this->makeValidator(['DB_HOST' => 'localhost']);
        $v->required('DB_HOST')->notEmpty()->assert();
        $this->addToAssertionCount(1); // no exception: the variables are valid
    }

    #[Test]
    public function notEmptyFails(): void
    {
        $v = $this->makeValidator(['DB_HOST' => '   ']);

        $this->expectException(ValidationException::class);

        $v->required('DB_HOST')->notEmpty()->assert();
    }

    // ── IsInteger ────────────────────────────────────────────────────────

    #[Test]
    public function isIntegerPasses(): void
    {
        $v = $this->makeValidator(['DB_PORT' => '5432']);
        $v->required('DB_PORT')->isInteger()->assert();
        $this->addToAssertionCount(1); // no exception: the variables are valid
    }

    #[Test]
    public function isIntegerFailsOnFloat(): void
    {
        $v = $this->makeValidator(['DB_PORT' => '54.32']);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('must be an integer');

        $v->required('DB_PORT')->isInteger()->assert();
    }

    #[Test]
    public function isIntegerAcceptsSignedNumbers(): void
    {
        $v = $this->makeValidator(['OFFSET' => '-10']);
        $v->required('OFFSET')->isInteger()->assert();
        $this->addToAssertionCount(1); // no exception: the variables are valid
    }

    // ── Between ──────────────────────────────────────────────────────────

    #[Test]
    public function betweenPasses(): void
    {
        $v = $this->makeValidator(['PORT' => '8080']);
        $v->required('PORT')->isInteger()->between(1, 65535)->assert();
        $this->addToAssertionCount(1); // no exception: the variables are valid
    }

    #[Test]
    public function betweenFailsBelowMin(): void
    {
        $v = $this->makeValidator(['PORT' => '0']);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('between 1 and 65535');

        $v->required('PORT')->isInteger()->between(1, 65535)->assert();
    }

    #[Test]
    public function betweenFailsAboveMax(): void
    {
        $v = $this->makeValidator(['PORT' => '70000']);

        $this->expectException(ValidationException::class);

        $v->required('PORT')->isInteger()->between(1, 65535)->assert();
    }

    // ── IsBoolean ────────────────────────────────────────────────────────

    #[Test]
    public function isBooleanPassesForAllVariants(): void
    {
        foreach (['true', 'false', '1', '0', 'yes', 'no', 'on', 'off', 'TRUE', 'False'] as $val) {
            $v = $this->makeValidator(['DEBUG' => $val]);
            $v->required('DEBUG')->isBoolean()->assert();
        }

        $this->addToAssertionCount(1); // no exception: the variables are valid
    }

    #[Test]
    public function isBooleanFails(): void
    {
        $v = $this->makeValidator(['DEBUG' => 'maybe']);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('must be a boolean');

        $v->required('DEBUG')->isBoolean()->assert();
    }

    // ── AllowedValues ────────────────────────────────────────────────────

    #[Test]
    public function allowedValuesPasses(): void
    {
        $v = $this->makeValidator(['ENV' => 'production']);
        $v->allowedValues('ENV', ['local', 'staging', 'production'])->assert();
        $this->addToAssertionCount(1); // no exception: the variables are valid
    }

    #[Test]
    public function allowedValuesFails(): void
    {
        $v = $this->makeValidator(['ENV' => 'invalid']);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('must be one of');

        $v->allowedValues('ENV', ['local', 'staging', 'production'])->assert();
    }

    // ── MatchesRegex ─────────────────────────────────────────────────────

    #[Test]
    public function matchesRegexPasses(): void
    {
        $v = $this->makeValidator(['KEY' => str_repeat('ab', 16)]);
        $v->matchesRegex('KEY', '/\A[a-f0-9]{32}\z/')->assert();
        $this->addToAssertionCount(1); // no exception: the variables are valid
    }

    #[Test]
    public function matchesRegexFails(): void
    {
        $v = $this->makeValidator(['KEY' => 'short']);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('must match pattern');

        $v->matchesRegex('KEY', '/\A[a-f0-9]{32}\z/')->assert();
    }

    // ── URL ──────────────────────────────────────────────────────────────

    #[Test]
    public function urlPasses(): void
    {
        $v = $this->makeValidator(['APP_URL' => 'https://example.com']);
        $v->url('APP_URL')->assert();
        $this->addToAssertionCount(1); // no exception: the variables are valid
    }

    #[Test]
    public function urlFails(): void
    {
        $v = $this->makeValidator(['APP_URL' => 'not-a-url']);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('must be a valid URL');

        $v->url('APP_URL')->assert();
    }

    // ── Email ────────────────────────────────────────────────────────────

    #[Test]
    public function emailPasses(): void
    {
        $v = $this->makeValidator(['ADMIN' => 'admin@example.com']);
        $v->email('ADMIN')->assert();
        $this->addToAssertionCount(1); // no exception: the variables are valid
    }

    #[Test]
    public function emailFails(): void
    {
        $v = $this->makeValidator(['ADMIN' => 'not-an-email']);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('must be a valid email');

        $v->email('ADMIN')->assert();
    }

    // ── Custom ───────────────────────────────────────────────────────────

    #[Test]
    public function customCallbackPasses(): void
    {
        $v = $this->makeValidator(['DSN' => 'pgsql:host=localhost']);
        $v->custom('DSN', fn(string $v): bool => str_starts_with($v, 'pgsql:'))->assert();
        $this->addToAssertionCount(1); // no exception: the variables are valid
    }

    #[Test]
    public function customCallbackFails(): void
    {
        $v = $this->makeValidator(['DSN' => 'mysql:host=localhost']);

        $this->expectException(ValidationException::class);

        $v->custom('DSN', fn(string $v): bool => str_starts_with($v, 'pgsql:'), 'DSN must use pgsql driver.')->assert();
    }

    // ── IfPresent (conditional) ──────────────────────────────────────────

    #[Test]
    public function ifPresentSkipsMissingVariable(): void
    {
        $v = $this->makeValidator([]);
        $v->ifPresent('REDIS_HOST')->notEmpty()->assert();
        $this->addToAssertionCount(1); // no exception: the variables are valid
    }

    #[Test]
    public function ifPresentValidatesWhenPresent(): void
    {
        $v = $this->makeValidator(['REDIS_HOST' => '']);

        $this->expectException(ValidationException::class);

        $v->ifPresent('REDIS_HOST')->notEmpty()->assert();
    }

    // ── Batch Errors ─────────────────────────────────────────────────────

    #[Test]
    public function batchCollectsAllErrors(): void
    {
        $v = $this->makeValidator([
            'PORT' => 'abc',
            'DEBUG' => 'maybe',
        ]);

        try {
            $v->required('PORT', 'DEBUG', 'MISSING')
                ->isInteger('PORT')
                ->isBoolean('DEBUG')
                ->assert();
            self::fail('Expected ValidationException');
        } catch (ValidationException $e) {
            // MISSING is required, PORT is not integer, DEBUG is not boolean
            self::assertCount(3, $e->errors());
        }
    }

    // ── IsNumeric ────────────────────────────────────────────────────────

    #[Test]
    public function isNumericPasses(): void
    {
        foreach (['42', '3.14', '-0.5', '1e10'] as $val) {
            $v = $this->makeValidator(['N' => $val]);
            $v->required('N')->isNumeric()->assert();
        }

        $this->addToAssertionCount(1); // no exception: the variables are valid
    }

    #[Test]
    public function isNumericFails(): void
    {
        $v = $this->makeValidator(['N' => 'abc']);

        $this->expectException(ValidationException::class);

        $v->required('N')->isNumeric()->assert();
    }

    // ── Regression ───────────────────────────────────────────────────────

    #[Group('fail-closed')]
    #[Test]
    public function invalidRegexIsAConfigurationErrorNotAWarning(): void
    {
        $validator = new EnvironmentValidator(static fn(string $name): string => 'value');

        $this->expectException(ConfigurationException::class);

        $validator->matchesRegex('API_KEY', '/unterminated');
    }

    #[Test]
    public function errorsAreAvailableForEveryValidationFailureKind(): void
    {
        self::assertSame(
            ['A is required but not defined.', 'B is required but not defined.'],
            ValidationException::missingRequired(['A', 'B'])->errors(),
        );
        self::assertSame(
            ['Unknown type "uuid" for ID.'],
            ValidationException::schemaViolation('Unknown type "uuid" for ID.')->errors(),
        );
    }
}
