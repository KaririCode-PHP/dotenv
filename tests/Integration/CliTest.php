<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Integration;

use KaririCode\Dotenv\Core\DotenvParser;
use KaririCode\Dotenv\Core\Security\Encryptor;
use KaririCode\Dotenv\Dotenv;
use KaririCode\Dotenv\ValueObject\DotenvConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use PHPUnit\Framework\Attributes\Test;

/**
 * Runs bin/kariricode-dotenv as a real process and checks the documented
 * behaviour (docs/spec/SPEC-008-cli.md): output, files and exit codes.
 */
final class CliTest extends IntegrationTestCase
{
    #[Test]
    public function keygenPrintsKeyIdAndPrivateKey(): void
    {
        [$code, $out] = $this->runCli(['keygen']);

        self::assertSame(0, $code);
        self::assertMatchesRegularExpression('/^Key ID:\s+[0-9a-f]{8}$/m', $out);
        self::assertMatchesRegularExpression('/^DOTENV_PRIVATE_KEY=\s+[0-9a-f]{64}$/m', $out);
    }

    #[Test]
    public function encryptWithOutputLeavesInputUntouchedAndDecryptRestoresValues(): void
    {
        $original = "PASS='pa\$word'\nNOTE=abc # keep me\nMULTI=\"line1\nline2\"\n";
        $this->createEnvFile('.env', $original);
        $key = $this->generateKey();

        [$code, $out] = $this->runCli(['encrypt', '.env', "--key={$key}", '--output=.env.enc']);
        self::assertSame(0, $code);
        self::assertStringContainsString('✓ Encrypted 3 value(s) in .env.enc', $out);
        self::assertSame($original, file_get_contents($this->fixturesDir . '/.env'));

        [$code] = $this->runCli(['decrypt', '.env.enc', "--key={$key}", '--output=.env.dec']);
        self::assertSame(0, $code);

        $parser = new DotenvParser();
        self::assertSame(
            $parser->parse($original),
            $parser->parse((string) file_get_contents($this->fixturesDir . '/.env.dec')),
        );
    }

    /** @return iterable<string, array{string, int|null}> the output, and its mode when it is there before */
    public static function outputsOfDecrypt(): iterable
    {
        yield 'the file itself' => ['.env', 0o644];
        yield 'a new file' => ['.env.plain', null];
        yield 'another file that everyone may read' => ['.env.plain', 0o666];
        yield 'a file that the owner already has alone' => ['.env.plain', 0o600];
    }

    /** The file was created for everyone to read, and one that everyone could read stayed so. */
    #[DataProvider('outputsOfDecrypt')]
    #[Group('fail-closed')]
    #[RequiresOperatingSystemFamily('Linux')]
    #[Test]
    public function onlyTheOwnerMayReadWhatDecryptWrites(string $output, ?int $mode): void
    {
        $key = $this->generateKey();
        $this->createEnvFile('.env', 'A="' . new Encryptor($key)->encrypt('hunter2', 'A') . '"');
        $path = $this->fixturesDir . '/' . $output;

        if ($mode !== null) {
            touch($path);
            chmod($path, $mode);
        }

        [$code, , $err] = $this->runCli(['decrypt', '.env', "--key={$key}", "--output={$output}"]);

        self::assertSame([0, ''], [$code, $err]);
        self::assertStringContainsString('hunter2', (string) file_get_contents($path));
        self::assertSame(0o600, (int) fileperms($path) & 0o777);
    }

    /** A stream has no mode that decrypt could set. */
    #[Test]
    public function decryptCanPrintTheFile(): void
    {
        $key = $this->generateKey();
        $this->createEnvFile('.env', 'A="' . new Encryptor($key)->encrypt('hunter2', 'A') . '"');

        [$code, $out, $err] = $this->runCli(['decrypt', '.env', "--key={$key}", '--output=php://stdout']);

        self::assertSame([0, ''], [$code, $err]);
        self::assertStringContainsString("A='hunter2'", $out);
    }

    #[Group('fail-closed')]
    #[Test]
    public function decryptWithWrongKeyExitsOneWithACleanMessage(): void
    {
        $this->createEnvFile('.env', 'A=secret');
        $this->runCli(['encrypt', '.env', '--key=' . $this->generateKey()]);

        [$code, $out, $err] = $this->runCli(['decrypt', '.env', '--key=' . $this->generateKey()]);

        self::assertSame(1, $code);
        self::assertSame('', $out);
        self::assertSame("✗ [ENV_2752] Decryption failed — wrong key, corrupted payload, or the value of another variable.\n", $err);
    }

    #[Test]
    public function encryptUsesTheKeyOfTheProcessBeforeMakingOne(): void
    {
        $this->createEnvFile('.env', 'A=secret');
        $key = $this->generateKey();

        [$code, $out] = $this->runCli(['encrypt'], ['DOTENV_PRIVATE_KEY' => $key]);

        self::assertSame(0, $code);
        self::assertStringNotContainsString('Generated new encryption key', $out);
        self::assertStringNotContainsString($key, $out);
        self::assertSame('secret', new Encryptor($key)->decrypt(new DotenvParser()->parse((string) file_get_contents($this->fixturesDir . '/.env'))['A'], 'A'));
    }

    #[Test]
    public function encryptMakesAKeyWhenNoneIsGiven(): void
    {
        $this->createEnvFile('.env', 'A=secret');

        [$code, $out] = $this->runCli(['encrypt']);

        self::assertSame(0, $code);
        self::assertSame(1, preg_match('/^DOTENV_PRIVATE_KEY=([0-9a-f]{64})$/m', $out, $matches));
        self::assertSame('secret', new Encryptor($matches[1])->decrypt(new DotenvParser()->parse((string) file_get_contents($this->fixturesDir . '/.env'))['A'], 'A'));
    }

    /** @return iterable<string, array{string, string, list<string>}> */
    public static function keysThatAreRefused(): iterable
    {
        $noValue = "✗ --key needs a value. The shell variable you passed may be empty.\n";
        yield 'encrypt with an empty key' => ['A=secret', $noValue, ['encrypt', '--key=']];
        yield 'encrypt with a key without a value' => ['A=secret', $noValue, ['encrypt', '--key']];
        yield 'decrypt with an empty key' => ['A=secret', $noValue, ['decrypt', '--key=']];

        $locked = 'A="' . new Encryptor(str_repeat('ab', 32))->encrypt('x') . "\"\nB=new";
        $mixed = "✗ .env already holds encrypted values that this key cannot read. Encrypt with the key they were made with.\n";
        yield 'a second key for one file' => [$locked, $mixed, ['encrypt', '--key=' . str_repeat('cd', 32)]];
        yield 'a new key for a file that has one' => [$locked, $mixed, ['encrypt']];
    }

    /** @param list<string> $command */
    #[DataProvider('keysThatAreRefused')]
    #[Group('fail-closed')]
    #[Test]
    public function aKeyThatWouldSpoilTheFileIsRefused(string $content, string $message, array $command): void
    {
        $this->createEnvFile('.env', $content);

        [$code, $out, $err] = $this->runCli($command);

        self::assertSame([1, '', $message], [$code, $out, $err]);
        self::assertSame($content, file_get_contents($this->fixturesDir . '/.env'));
    }

    #[Test]
    public function exampleGenerateNeverCopiesMultilineBodies(): void
    {
        $this->createEnvFile('.env', "# keys\nAPP=demo\nRSA_KEY=\"-----BEGIN-----\nsecretbody==\n-----END-----\"\n");

        [$code] = $this->runCli(['example:generate', '.env', '--output=.env.example']);

        self::assertSame(0, $code);
        self::assertSame("# keys\nAPP=\nRSA_KEY=\n", file_get_contents($this->fixturesDir . '/.env.example'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function debugMasksEncryptedValuesUnlessRevealed(): void
    {
        $key = $this->generateKey();
        $this->createEnvFile('.env', "SECRET=hunter2\nPLAIN=visible");
        $this->runCli(['encrypt', '.env', "--key={$key}"]);
        $this->createEnvFile('.env.local', 'PLAIN=visible');

        [$code, $out] = $this->runCli(['debug'], ['DOTENV_PRIVATE_KEY' => $key]);
        self::assertSame(0, $code);
        self::assertMatchesRegularExpression('/^SECRET\s+String\s+\.env\s+\[encrypted\]$/m', $out);
        self::assertStringNotContainsString('hunter2', $out);

        [, $revealed] = $this->runCli(['debug', '--reveal'], ['DOTENV_PRIVATE_KEY' => $key]);
        self::assertStringContainsString("'hunter2'", $revealed);
    }

    #[Group('fail-closed')]
    #[Test]
    public function debugMasksEveryValueBuiltFromAnEncryptedOne(): void
    {
        $key = $this->generateKey();
        $secret = new Encryptor($key)->encrypt('hunter2');
        $this->createEnvFile('.env', implode("\n", [
            'LOCKED="' . $secret . '"',
            'DIRECT=${LOCKED}',
            'BARE=$LOCKED',
            'INSIDE="user:${LOCKED}@db"',
            'THROUGH="again ${INSIDE}"',
            'FALLBACK=${LOCKED:-none}',
            'PRESENT=${LOCKED:+present}',
            'LITERAL=\'${LOCKED}\'',
            'HOST=db.internal',
            'URL=https://${HOST}/',
        ]));
        $this->createEnvFile('.env.local', "LATER=\${LOCKED}\nLATER_THROUGH=\${THROUGH}\nLATER_URL=\${URL}");

        [$code, $out] = $this->runCli(['debug'], ['DOTENV_PRIVATE_KEY' => $key]);

        self::assertSame(0, $code);
        self::assertStringNotContainsString('hunter2', $out);

        foreach (['LOCKED', 'DIRECT', 'BARE', 'INSIDE', 'THROUGH', 'FALLBACK', 'PRESENT', 'LATER', 'LATER_THROUGH'] as $masked) {
            self::assertMatchesRegularExpression("/^{$masked} .* \\[encrypted\\]$/m", $out);
        }

        self::assertMatchesRegularExpression('/^LITERAL .*\'\$\{LOCKED\}\'$/m', $out);
        self::assertMatchesRegularExpression('/^LATER_URL .*\'https:\/\/db\.internal\/\'$/m', $out);

        [, $revealed] = $this->runCli(['debug', '--reveal'], ['DOTENV_PRIVATE_KEY' => $key]);
        self::assertStringContainsString("'again user:hunter2@db'", $revealed);
    }

    #[Group('fail-closed')]
    #[Test]
    public function debugFollowsTheDefinitionThatIsInForce(): void
    {
        $key = $this->generateKey();
        $secret = new Encryptor($key)->encrypt('hunter2');
        $this->createEnvFile('.env', "A=\"{$secret}\"\nCOPY=\${A}\nA=open\nOPEN=\${A}\nAGAIN=\${COPY}\nCOPY=plain\nTOKEN=\${AGAIN}\nPLAIN=\${COPY}");
        $this->createEnvFile('.env.local', "AGAIN=public\nAFTER=\${AGAIN}\nKEPT=\${TOKEN}");

        [$code, $out] = $this->runCli(['debug'], ['DOTENV_PRIVATE_KEY' => $key]);

        self::assertSame(0, $code);
        self::assertStringNotContainsString('hunter2', $out);
        self::assertMatchesRegularExpression('/^TOKEN .* \[encrypted\]$/m', $out);
        self::assertMatchesRegularExpression('/^KEPT .* \[encrypted\]$/m', $out);

        foreach (['A' => 'open', 'OPEN' => 'open', 'COPY' => 'plain', 'PLAIN' => 'plain', 'AGAIN' => 'public', 'AFTER' => 'public'] as $name => $value) {
            self::assertMatchesRegularExpression("/^{$name} .*'{$value}'/m", $out);
        }
    }

    /**
     * The process already holds LOCKED, which a file stores encrypted: a reference reads the process.
     *
     * @return iterable<string, array{list<string>, list<string>}>
     */
    public static function filesThatReadAnEncryptedNameFromTheProcess(): iterable
    {
        yield 'after it' => [['LOCKED="%s"', 'DIRECT=${LOCKED}', 'THROUGH="u:${DIRECT}@h"'], []];
        yield 'before it' => [['DIRECT=${LOCKED}', 'THROUGH="u:${DIRECT}@h"', 'LOCKED="%s"'], []];
        yield 'in a later file' => [['LOCKED="%s"'], ['DIRECT=${LOCKED}', 'THROUGH="u:${DIRECT}@h"']];
        yield 'in an earlier file' => [['DIRECT=${LOCKED}', 'THROUGH="u:${DIRECT}@h"'], ['LOCKED="%s"']];
        yield 'across files' => [['LOCKED="%s"', 'DIRECT=${LOCKED}'], ['THROUGH="u:${DIRECT}@h"']];
        yield 'through a name the process holds too' => [['LOCKED="%s"', 'HELD=${LOCKED}', 'DIRECT=${HELD}', 'THROUGH="u:${DIRECT}@h"'], []];
    }

    /**
     * @param list<string> $base
     * @param list<string> $local
     */
    #[DataProvider('filesThatReadAnEncryptedNameFromTheProcess')]
    #[Group('fail-closed')]
    #[Test]
    public function debugMasksWhatTheProcessSuppliesForAnEncryptedName(array $base, array $local): void
    {
        $key = $this->generateKey();
        $secret = new Encryptor($key)->encrypt('in-the-file');
        $this->createEnvFile('.env', str_replace('%s', $secret, implode("\n", [...$base, 'SHOWN=${OPEN}'])));
        $this->createEnvFile('.env.local', str_replace('%s', $secret, implode("\n", $local)));

        foreach (['skip-existing', 'overwrite'] as $mode) {
            [$code, $out] = $this->runCli(
                ['debug', "--mode={$mode}"],
                ['DOTENV_PRIVATE_KEY' => $key, 'LOCKED' => 'hunter2', 'HELD' => 'hunter2', 'OPEN' => 'public'],
            );

            self::assertSame(0, $code);
            self::assertStringNotContainsString('hunter2', $out);
            self::assertStringNotContainsString('in-the-file', $out);
            self::assertMatchesRegularExpression('/^DIRECT .* \[encrypted\]$/m', $out);
            self::assertMatchesRegularExpression('/^THROUGH .* \[encrypted\]$/m', $out);
            self::assertMatchesRegularExpression("/^SHOWN .*'public'$/m", $out);
        }
    }

    /** Only the last definition counted, and the value of the process was printed. */
    #[Group('fail-closed')]
    #[Test]
    public function debugMasksTheProcessValueOfANameThatWasEverStoredEncrypted(): void
    {
        $key = $this->generateKey();
        $this->createEnvFile('.env', 'LOCKED="' . new Encryptor($key)->encrypt('in-the-file') . "\"\nLOCKED=open\nDIRECT=\${LOCKED}\nDERIVED=\${LOCKED}\nDERIVED=open\nTHROUGH=\${DERIVED}");

        [$code, $out] = $this->runCli(['debug', '--mode=skip-existing'], ['DOTENV_PRIVATE_KEY' => $key, 'LOCKED' => 'hunter2', 'DERIVED' => 'hunter2']);

        self::assertSame(0, $code);
        self::assertStringNotContainsString('hunter2', $out);
        self::assertMatchesRegularExpression('/^DIRECT .* \[encrypted\]$/m', $out);
        self::assertMatchesRegularExpression('/^THROUGH .* \[encrypted\]$/m', $out);
    }

    #[Test]
    public function validateWithSchemaListsEveryError(): void
    {
        $this->createEnvFile('.env', 'DB_PORT=abc');
        $this->createEnvFile('.env.schema', "[DB_HOST]\nrequired = true\n\n[DB_PORT]\ntype = integer\n");

        [$code, , $err] = $this->runCli(['validate', '--schema=.env.schema']);

        self::assertSame(1, $code);
        self::assertSame(
            "✗ Schema validation failed:\n  - DB_HOST is required but not defined.\n  - DB_PORT must be an integer.\n",
            $err,
        );
    }

    #[Test]
    public function validateAcceptsVariablesInjectedByTheProcessWithoutEnvSuperglobal(): void
    {
        $this->createEnvFile('.env', 'APP_NAME=demo');
        $this->createEnvFile('.env.example', "APP_NAME=\nDB_PASSWORD=");

        [$code, $out, $err] = $this->runCli(
            ['validate'],
            ['DB_PASSWORD' => 'from-orchestrator'],
            ['-d', 'variables_order=GPCS'],
        );

        self::assertSame(0, $code, $err);
        self::assertStringContainsString('All variables from .env.example are defined', $out);
    }

    #[Test]
    public function validateListsEveryMissingVariable(): void
    {
        $this->createEnvFile('.env', 'APP_NAME=demo');
        $this->createEnvFile('.env.example', "APP_NAME=\nDB_HOST=\nDB_PASSWORD=");

        [$code, , $err] = $this->runCli(['validate']);

        self::assertSame(1, $code);
        self::assertStringContainsString('DB_HOST is required but not defined.', $err);
        self::assertStringContainsString('DB_PASSWORD is required but not defined.', $err);
    }

    #[Test]
    public function cacheDumpReportsEnvironmentResolvedFromProcess(): void
    {
        $this->createEnvFile('.env', 'DB_HOST=base');
        $this->createEnvFile('.env.production', 'DB_HOST=prod-host');

        [$code, $out] = $this->runCli(['cache:dump'], ['APP_ENV' => 'production']);
        self::assertSame(0, $code);
        self::assertStringContainsString('environment: production', $out);

        $_ENV['APP_ENV'] = 'production';
        $app = new Dotenv($this->fixturesDir, new DotenvConfiguration(
            cachePath: $this->fixturesDir . '/.env.cache.php',
        ));
        $app->bootEnv();

        self::assertSame('production', $app->environment());
        self::assertSame('prod-host', $app->get('DB_HOST'));
        self::assertSame('cache', $app->debug()['DB_HOST']['source']);
    }

    #[Test]
    public function cacheDumpIsUsedByAnApplicationCallingBootEnv(): void
    {
        $this->createEnvFile('.env', 'DB_HOST=base');
        $this->createEnvFile('.env.production', 'DB_HOST=prod-host');

        [$code, $out] = $this->runCli(['cache:dump', '--env=production']);
        self::assertSame(0, $code);
        self::assertStringContainsString('environment: production', $out);

        $app = new Dotenv($this->fixturesDir, new DotenvConfiguration(
            cachePath: $this->fixturesDir . '/.env.cache.php',
            environmentName: 'production',
        ));
        $app->bootEnv();

        self::assertSame('prod-host', $app->get('DB_HOST'));
        self::assertSame('cache', $app->debug()['DB_HOST']['source']);
    }

    #[Test]
    public function diffComparesParsedValues(): void
    {
        $this->createEnvFile('a.env', "A=\"x\"\nB=1\nONLY_A=1");
        $this->createEnvFile('b.env', "A=x\nB=2\nONLY_B=1");

        [$code, $out] = $this->runCli(['diff', 'a.env', 'b.env']);

        self::assertSame(0, $code);
        self::assertSame(
            "Only in a.env:\n  + ONLY_A\nOnly in b.env:\n  + ONLY_B\nDifferent values:\n  ~ B\n    a.env: 1\n    b.env: 2\n",
            $out,
        );
    }

    #[Test]
    public function unknownCommandAndInvalidModeExitOne(): void
    {
        self::assertSame(1, $this->runCli(['nope'])[0]);

        [$code, , $err] = $this->runCli(['debug', '--mode=sometimes']);
        self::assertSame(1, $code);
        self::assertStringContainsString("Invalid value 'sometimes' for --mode", $err);
    }

    private function generateKey(): string
    {
        self::assertSame(1, preg_match('/DOTENV_PRIVATE_KEY=\s+([0-9a-f]{64})/', $this->runCli(['keygen'])[1] ?? '', $matches));

        return $matches[1];
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $env
     * @param list<string> $phpArguments Interpreter flags, e.g. ['-d', 'variables_order=GPCS'].
     *
     * @return array{0: int, 1: string, 2: string} [exit code, stdout, stderr]
     */
    private function runCli(array $arguments, array $env = [], array $phpArguments = []): array
    {
        $command = array_merge([PHP_BINARY], $phpArguments, [dirname(__DIR__, 2) . '/bin/kariricode-dotenv'], $arguments);
        $baseEnv = array_filter(
            getenv(),
            static fn(string $name): bool => !in_array($name, ['APP_ENV', 'DOTENV_PRIVATE_KEY'], true),
            ARRAY_FILTER_USE_KEY,
        );

        $process = proc_open(
            $command,
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->fixturesDir,
            array_merge($baseEnv, $env),
        );
        self::assertIsResource($process);

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }

    #[Group('fail-closed')]
    #[Test]
    public function twoEncryptedValuesThatWereSwappedAreRefused(): void
    {
        $key = $this->generateKey();
        $this->createEnvFile('.env', "DB_PASSWORD=first\nAPI_KEY=second");
        [$code] = $this->runCli(['encrypt', '.env', "--key={$key}"]);
        self::assertSame(0, $code);
        $lines = explode("\n", (string) file_get_contents($this->fixturesDir . '/.env'));
        self::assertMatchesRegularExpression('/\ADB_PASSWORD="(encrypted:v2:.+)"\z/', $lines[0]);
        file_put_contents($this->fixturesDir . '/.env', strtr(implode("\n", $lines), ['DB_PASSWORD' => 'API_KEY', 'API_KEY' => 'DB_PASSWORD']));

        [$code, $out, $err] = $this->runCli(['debug', '--reveal'], ['DOTENV_PRIVATE_KEY' => $key]);

        self::assertSame([1, "✗ [ENV_2752] Decryption failed — wrong key, corrupted payload, or the value of another variable.\n"], [$code, $err]);
        self::assertStringNotContainsString('first', $out);
    }

    /** Each file has its own nonce, so only the plain values can be compared. */
    #[Test]
    public function diffComparesTheValuesOfBothFormats(): void
    {
        $key = $this->generateKey();
        $encryptor = new Encryptor($key);
        $this->createEnvFile('a.env', 'SAME="' . $encryptor->encrypt('one') . '"' . "\n" . 'OTHER="' . $encryptor->encrypt('two', 'OTHER') . '"');
        $this->createEnvFile('b.env', 'SAME="' . $encryptor->encrypt('one', 'SAME') . '"' . "\n" . 'OTHER="' . $encryptor->encrypt('three', 'OTHER') . '"');

        [, $out] = $this->runCli(['diff', 'a.env', 'b.env'], ['DOTENV_PRIVATE_KEY' => $key]);

        self::assertStringContainsString('OTHER', $out);
        self::assertStringNotContainsString('SAME', $out);
    }
}
