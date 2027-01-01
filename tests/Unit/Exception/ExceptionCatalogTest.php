<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Dotenv\Exception\CacheException;
use KaririCode\Dotenv\Exception\ConfigurationException;
use KaririCode\Dotenv\Exception\ConversionException;
use KaririCode\Dotenv\Exception\DotenvException;
use KaririCode\Dotenv\Exception\EncryptionException;
use KaririCode\Dotenv\Exception\EnvCode;
use KaririCode\Dotenv\Exception\FileNotFoundException;
use KaririCode\Dotenv\Exception\ImmutableException;
use KaririCode\Dotenv\Exception\ParseException;
use KaririCode\Dotenv\Exception\ValidationException;
use KaririCode\Exception\CodeBlock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExceptionCatalogTest extends TestCase
{
    /**
     * The factories run inside the test, so coverage (and mutation
     * testing) attributes them to it.
     *
     * @return iterable<string, array{\Closure(): DotenvException, EnvCode, class-string, string}>
     */
    public static function exceptions(): iterable
    {
        yield 'invalid variable name' => [
            static fn(): DotenvException => ParseException::invalidVariableName('1BAD', 3, '.env'),
            EnvCode::InvalidVariableName,
            Validation::class,
            '[ENV_2700] Invalid variable name "1BAD" at line 3 in ".env". Names must match [A-Za-z_][A-Za-z0-9_.]* (letters, digits, underscores, dots).',
        ];
        yield 'variable name invalid, never repeated' => [
            static fn(): DotenvException => ParseException::variableNameInvalid(3, '.env'),
            EnvCode::InvalidVariableName,
            Validation::class,
            '[ENV_2700] Invalid variable name at line 3 in ".env". Names must match [A-Za-z_][A-Za-z0-9_.]* (letters, digits, underscores, dots).',
        ];
        yield 'invalid strict variable name' => [
            static fn(): DotenvException => ParseException::invalidVariableName('lower', 1, '/app/.env', true),
            EnvCode::InvalidVariableName,
            Validation::class,
            '[ENV_2700] Invalid variable name "lower" at line 1 in "/app/.env". Names must match [A-Z][A-Z0-9_]* (uppercase letters, digits, underscores).',
        ];
        yield 'unterminated quote' => [
            static fn(): DotenvException => ParseException::unterminatedQuote(7, '.env.local'),
            EnvCode::UnterminatedQuote,
            Validation::class,
            '[ENV_2701] Unterminated quoted value at line 7 in ".env.local"',
        ];
        yield 'file not found' => [
            static fn(): DotenvException => FileNotFoundException::forPath('/app/.env'),
            EnvCode::FileNotFound,
            NotFound::class,
            '[ENV_2710] Environment file not found or not readable: "/app/.env"',
        ];
        yield 'already defined' => [
            static fn(): DotenvException => ImmutableException::alreadyDefined('APP_ENV'),
            EnvCode::AlreadyDefined,
            Runtime::class,
            '[ENV_2711] Environment variable "APP_ENV" is already defined and cannot be overwritten in Immutable mode.',
        ];
        yield 'invalid environment name' => [
            static fn(): DotenvException => ConfigurationException::invalidEnvironmentName('../etc'),
            EnvCode::InvalidEnvironmentName,
            Configuration::class,
            "[ENV_2720] Invalid environment name \"../etc\". Use letters, digits, '_' or '-' (e.g. production, staging-eu).",
        ];
        yield 'invalid environment name, never repeated' => [
            static fn(): DotenvException => ConfigurationException::environmentNameInvalid(),
            EnvCode::InvalidEnvironmentName,
            Configuration::class,
            "[ENV_2720] Invalid environment name. Use letters, digits, '_' or '-' (e.g. production, staging-eu).",
        ];
        yield 'empty separator' => [
            static fn(): DotenvException => ConfigurationException::emptySeparator(),
            EnvCode::EmptySeparator,
            Configuration::class,
            '[ENV_2721] CSV separator must be a non-empty string.',
        ];
        yield 'invalid option' => [
            static fn(): DotenvException => ConfigurationException::invalidOption('mode', 'sometimes', 'immutable, overwrite'),
            EnvCode::InvalidOption,
            Configuration::class,
            "[ENV_2722] Invalid value 'sometimes' for --mode. Allowed: immutable, overwrite.",
        ];
        yield 'option value not allowed' => [
            static fn(): DotenvException => ConfigurationException::optionValueNotAllowed('mode', ['immutable', 'overwrite']),
            EnvCode::InvalidOption,
            Configuration::class,
            '[ENV_2722] Invalid value for --mode. Allowed: immutable, overwrite.',
        ];
        yield 'invalid regex pattern' => [
            static fn(): DotenvException => ConfigurationException::invalidRegexPattern('/unterminated'),
            EnvCode::InvalidRegexPattern,
            Configuration::class,
            '[ENV_2723] Invalid regular expression: "/unterminated"',
        ];
        yield 'invalid regex' => [
            static fn(): DotenvException => ConfigurationException::invalidRegex('/unterminated'),
            EnvCode::InvalidRegexPattern,
            Configuration::class,
            '[ENV_2723] Invalid regular expression: it is empty or does not compile.',
        ];
        yield 'invalid encryption key' => [
            static fn(): DotenvException => ConfigurationException::invalidEncryptionKey(),
            EnvCode::InvalidEncryptionKey,
            Configuration::class,
            '[ENV_2724] Encryption key must be 32 raw bytes or a 64-character hex string (256-bit).',
        ];
        yield 'invalid private key' => [
            static fn(): DotenvException => ConfigurationException::invalidPrivateKey(),
            EnvCode::InvalidPrivateKey,
            Configuration::class,
            '[ENV_2725] Private key must be a 64-character hex string (256-bit).',
        ];
        yield 'missing required' => [
            static fn(): DotenvException => ValidationException::missingRequired(['DB_HOST', 'DB_PORT']),
            EnvCode::MissingRequired,
            Validation::class,
            '[ENV_2730] Missing required environment variables: DB_HOST, DB_PORT',
        ];
        yield 'validation failed' => [
            static fn(): DotenvException => ValidationException::batchErrors(['PORT must be an integer.', 'DEBUG must be a boolean.']),
            EnvCode::ValidationFailed,
            Validation::class,
            '[ENV_2731] Environment validation failed: PORT must be an integer. DEBUG must be a boolean.',
        ];
        yield 'schema violation' => [
            static fn(): DotenvException => ValidationException::schemaViolation("Unknown type 'uuid' for [ID]."),
            EnvCode::SchemaViolation,
            Validation::class,
            "[ENV_2732] Schema validation failed: Unknown type 'uuid' for [ID].",
        ];
        yield 'schema header invalid' => [
            static fn(): DotenvException => ValidationException::schemaHeaderInvalid(7),
            EnvCode::SchemaViolation,
            Validation::class,
            '[ENV_2732] Schema validation failed: line 7 starts with "[" and is no section header such as [DB_PORT].',
        ];
        yield 'unknown schema type' => [
            static fn(): DotenvException => ValidationException::unknownSchemaType('ID'),
            EnvCode::SchemaViolation,
            Validation::class,
            '[ENV_2732] Schema validation failed: "ID" has a type the schema does not know.',
        ];
        yield 'invalid base64' => [
            static fn(): DotenvException => ConversionException::invalidBase64(),
            EnvCode::InvalidBase64,
            Validation::class,
            '[ENV_2740] Invalid base64 value: cannot decode.',
        ];
        yield 'json structure expected' => [
            static fn(): DotenvException => ConversionException::jsonStructureExpected('JSON array'),
            EnvCode::JsonStructureExpected,
            Validation::class,
            '[ENV_2741] Value is valid JSON but not a JSON array.',
        ];
        yield 'encryption failed' => [
            static fn(): DotenvException => EncryptionException::encryptionFailed('error:1C800064:Provider routines::bad decrypt'),
            EnvCode::EncryptionFailed,
            Runtime::class,
            '[ENV_2750] Encryption failed: error:1C800064:Provider routines::bad decrypt',
        ];
        yield 'encryption refused' => [
            static fn(): DotenvException => EncryptionException::encryptionRefused('error:0A000086:SSL routines'),
            EnvCode::EncryptionFailed,
            Runtime::class,
            '[ENV_2750] Encryption failed: OpenSSL could not encrypt the value.',
        ];
        yield 'malformed payload' => [
            static fn(): DotenvException => EncryptionException::malformedPayload(),
            EnvCode::MalformedPayload,
            Runtime::class,
            '[ENV_2751] Invalid encrypted payload: malformed base64 or too short.',
        ];
        yield 'decryption failed' => [
            static fn(): DotenvException => EncryptionException::decryptionFailed(),
            EnvCode::DecryptionFailed,
            Runtime::class,
            '[ENV_2752] Decryption failed — wrong key, corrupted payload, or the value of another variable.',
        ];
        yield 'cache write failed' => [
            static fn(): DotenvException => CacheException::writeFailed('/var/cache/.env.cache.php'),
            EnvCode::CacheWriteFailed,
            Runtime::class,
            '[ENV_2760] Failed to write cache file: "/var/cache/.env.cache.php"',
        ];
        yield 'cache not loaded' => [
            static fn(): DotenvException => CacheException::notLoaded(),
            EnvCode::CacheNotLoaded,
            Runtime::class,
            '[ENV_2761] Cannot dump the cache before load(), safeLoad() or bootEnv() has run.',
        ];
    }

    /**
     * @param \Closure(): DotenvException $factory
     * @param class-string $family
     */
    #[Test]
    #[DataProvider('exceptions')]
    public function everyFactoryCarriesItsCodeFamilyAndMessage(\Closure $factory, EnvCode $code, string $family, string $message): void
    {
        $exception = $factory();

        self::assertSame($code, $exception->errorCode);
        self::assertSame($code->value, $exception->getCode());
        self::assertInstanceOf($family, $exception);
        self::assertSame($message, $exception->getMessage());
    }

    #[Test]
    public function theCatalogCoversEveryCode(): void
    {
        $covered = array_map(static fn(array $row): EnvCode => $row[1], iterator_to_array(self::exceptions()));

        self::assertSame(EnvCode::cases(), array_values(array_unique($covered, SORT_REGULAR)));
    }

    #[Test]
    public function theCodesSitInTheEnvBlock(): void
    {
        self::assertSame('ENV', EnvCode::prefix());
        self::assertEquals(new CodeBlock(2700, 2799), EnvCode::block());
    }

    #[Test]
    public function validationErrorsListOneMessagePerFailure(): void
    {
        self::assertSame(
            ['A is required but not defined.', 'B is required but not defined.'],
            ValidationException::missingRequired(['A', 'B'])->errors(),
        );
        self::assertSame(['X must be set.', 'Y must be set.'], ValidationException::batchErrors(['X must be set.', 'Y must be set.'])->errors());
        self::assertSame(['Unknown type "uuid" for ID.'], ValidationException::schemaViolation('Unknown type "uuid" for ID.')->errors());
    }

    #[Group('fail-closed')]
    #[Test]
    public function controlCharactersInANameCannotForgeALogLine(): void
    {
        $message = ImmutableException::alreadyDefined("APP\n[ENV_2700] forged")->getMessage();

        self::assertStringNotContainsString("\n", $message);
        self::assertStringContainsString('APP\\n[ENV_2700] forged', $message);
    }

    #[Test]
    public function whatAHandlerReadsIsTypedData(): void
    {
        $option = ConfigurationException::optionValueNotAllowed('mode', ['immutable', 'overwrite']);
        $parse = ParseException::variableNameInvalid(3, '.env');
        $quote = ParseException::unterminatedQuote(7, '/app/.env');

        self::assertSame(['mode', ['immutable', 'overwrite']], [$option->option, $option->allowed]);
        self::assertSame('/unterminated', ConfigurationException::invalidRegex('/unterminated')->pattern);
        self::assertSame([3, '.env', 7, '/app/.env'], [$parse->lineNumber, $parse->filePath, $quote->lineNumber, $quote->filePath]);
        self::assertSame('/app/.env', FileNotFoundException::forPath('/app/.env')->path);
        self::assertSame('/tmp/env.php', CacheException::writeFailed('/tmp/env.php')->path);
        self::assertSame('APP_ENV', ImmutableException::alreadyDefined('APP_ENV')->variable);
        self::assertSame('JSON array', ConversionException::jsonStructureExpected('JSON array')->expected);
        self::assertSame('error:0A000086', EncryptionException::encryptionRefused('error:0A000086')->opensslError);
        self::assertNull(EncryptionException::encryptionRefused(null)->opensslError);
        self::assertSame(['"ID" has a type the schema does not know.'], ValidationException::unknownSchemaType('ID')->errors());
    }

    #[Test]
    public function aFiveZeroCallerCanStillBuildTheSevenExceptionsWithNew(): void
    {
        /** @psalm-suppress DeprecatedMethod the deprecated constructors are the subject of the test (ADR-012) */
        $built = [
            new CacheException(EnvCode::CacheWriteFailed, 'x'),
            new ConfigurationException(EnvCode::InvalidOption, 'x'),
            new ConversionException(EnvCode::InvalidBase64, 'x'),
            new EncryptionException(EnvCode::EncryptionFailed, 'x'),
            new FileNotFoundException(EnvCode::FileNotFound, 'x'),
            new ImmutableException(EnvCode::AlreadyDefined, 'x'),
            new ParseException(EnvCode::UnterminatedQuote, 'x'),
        ];

        self::assertSame([2760, 2722, 2740, 2750, 2710, 2711, 2701], array_map(static fn(\Throwable $error): int => $error->getCode(), $built));
    }
}
