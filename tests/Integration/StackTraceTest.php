<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Integration;

use KaririCode\Dotenv\Core\DotenvParser;
use KaririCode\Dotenv\Core\Processor\Base64DecodeProcessor;
use KaririCode\Dotenv\Core\Security\Encryptor;
use KaririCode\Dotenv\Core\Security\EnvFileCipher;
use KaririCode\Dotenv\Core\Security\KeyPair;
use KaririCode\Dotenv\Core\Type\Caster\JsonCaster;
use KaririCode\Dotenv\Core\Validation\EnvironmentValidator;
use KaririCode\Dotenv\Dotenv;
use KaririCode\Dotenv\Enum\LoadMode;
use KaririCode\Dotenv\ValueObject\DotenvConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * What a stack trace shows when PHP keeps the arguments of each call in it,
 * as it does without a php.ini (zend.exception_ignore_args is then off). The
 * calls of PHP's own functions are outside the library's reach.
 */
final class StackTraceTest extends IntegrationTestCase
{
    private const string VALUE = 'kc-sample-value';

    private string|false $ignoreArguments = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ignoreArguments = ini_set('zend.exception_ignore_args', '0');
    }

    protected function tearDown(): void
    {
        ini_set('zend.exception_ignore_args', (string) $this->ignoreArguments);
        parent::tearDown();
    }

    /** @return iterable<string, array{\Closure(string): mixed}> */
    public static function failures(): iterable
    {
        $files = static function (string $directory, string $content): string {
            file_put_contents($directory . '/.env', $content);

            return $directory;
        };

        yield 'a variable the process defines' => [static function (string $directory) use ($files): void {
            $_ENV['KC_HELD'] = 'process';
            new Dotenv($files($directory, 'KC_HELD=' . self::VALUE))->load();
        }];
        yield 'a processor that refuses the value' => [static function (string $directory) use ($files): void {
            $dotenv = new Dotenv($files($directory, 'KC_VALUE=' . self::VALUE), new DotenvConfiguration(loadMode: LoadMode::Overwrite));
            $dotenv->addProcessor('*', new Base64DecodeProcessor());
            $dotenv->load();
        }];
        yield 'a syntax error after the value' => [static fn(): array => new DotenvParser()->parse('A=' . self::VALUE . "\nB=\"" . self::VALUE)];
        yield 'a single quote that does not close' => [static fn(): array => new DotenvParser()->parse("B='" . self::VALUE)];
        yield 'a value after one that cannot be opened' => [static function (string $directory) use ($files): void {
            $other = new Encryptor(str_repeat('b', 32))->encrypt('x', 'B');
            new Dotenv($files($directory, 'A=' . self::VALUE . "\nB={$other}\nC=\"\${B}\""), new DotenvConfiguration(loadMode: LoadMode::Overwrite, encryptionKey: str_repeat('a', 32)))->load();
        }];
        yield 'a syntax error after the value, in a file' => [static fn(string $directory) => new Dotenv($files($directory, 'A=' . self::VALUE . "\nB='open"))->load()];
        yield 'a caster' => [static fn(): array => new JsonCaster()->cast(self::VALUE)];
        yield 'an encryption key of the wrong length' => [static fn(): Encryptor => new Encryptor(self::VALUE)];
        yield 'a private key of the wrong length' => [static fn(): KeyPair => KeyPair::fromPrivateKey(self::VALUE)];
        yield 'a file encrypted with another key' => [static fn(): mixed => new EnvFileCipher(new Encryptor(str_repeat('a', 32)))
            ->decrypt('A=' . self::VALUE . "\nB=" . new Encryptor(str_repeat('b', 32))->encrypt('x'))];
        yield 'a file to encrypt with a syntax error' => [static fn(): mixed => new EnvFileCipher(new Encryptor(str_repeat('a', 32)))
            ->encrypt('A=' . self::VALUE . "\nB='open")];
        yield 'a validation rule' => [static function (): void {
            new EnvironmentValidator(static fn(): string => self::VALUE)
                ->custom('A', static fn(): bool => throw new \RuntimeException('rule failed'))
                ->assert();
        }];
    }

    /** @param \Closure(string): mixed $failure */
    #[DataProvider('failures')]
    #[Group('fail-closed')]
    #[Test]
    public function theLibrarysCallsShowNoValueAndNoKey(\Closure $failure): void
    {
        try {
            $failure($this->fixturesDir);
        } catch (\Throwable $thrown) {
            self::assertSame([], self::callsShowing(self::VALUE, $thrown));

            return;
        }

        self::fail('the operation was not refused');
    }

    /** @return list<string> The methods of this library whose arguments hold the text. */
    private static function callsShowing(string $text, \Throwable $thrown): array
    {
        $calls = [];

        foreach ($thrown->getTrace() as $frame) {
            $class = $frame['class'] ?? '';

            foreach ($frame['args'] ?? [] as $argument) {
                if (self::holds($argument, $text) && preg_match('/\AKaririCode\\\\Dotenv\\\\(?!Tests)/', $class) === 1) {
                    $calls[] = $class . '::' . $frame['function'];
                }
            }
        }

        return $calls;
    }

    /**
     * Whether a tool that dumps an argument, its private properties and what a closure captured would show the text.
     *
     * @param array<int, true> $seen
     */
    private static function holds(mixed $value, string $text, array $seen = []): bool
    {
        if (is_string($value)) {
            return str_contains($value, $text);
        }

        if (is_object($value)) {
            if (isset($seen[spl_object_id($value)]) || $value instanceof \UnitEnum) {
                return false;
            }

            $seen[spl_object_id($value)] = true;
            $value = $value instanceof \Closure
                ? [new \ReflectionFunction($value)->getClosureThis(), new \ReflectionFunction($value)->getStaticVariables()]
                : (array) $value;
        }

        return is_array($value) && array_any($value, static fn(mixed $part): bool => self::holds($part, $text, $seen));
    }
}
