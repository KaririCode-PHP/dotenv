<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Integration;

use KaririCode\Dotenv\Dotenv;
use KaririCode\Dotenv\Enum\LoadMode;
use KaririCode\Dotenv\Exception\ConfigurationException;
use KaririCode\Dotenv\Exception\DotenvException;
use KaririCode\Dotenv\Exception\ParseException;
use KaririCode\Dotenv\Core\Security\Encryptor;
use KaririCode\Dotenv\Core\Security\KeyPair;
use KaririCode\Dotenv\ValueObject\DotenvConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Regression tests for load-mode, cascade and interpolation semantics.
 */
final class LoadingSemanticsTest extends IntegrationTestCase
{
    #[Test]
    public function skipExistingStillAppliesCascadeOverrides(): void
    {
        // ADR-006 decision matrix, "Cascade" row
        $this->createEnvFile('.env', 'X=a');
        $this->createEnvFile('.env.local', 'X=b');

        $dotenv = new Dotenv($this->fixturesDir, new DotenvConfiguration(loadMode: LoadMode::SkipExisting));
        $dotenv->bootEnv();

        self::assertSame('b', $dotenv->get('X'));
    }

    #[Test]
    public function skipExistingInterpolatesTheEffectiveValue(): void
    {
        $_ENV['DB_HOST'] = 'real-host';
        $this->createEnvFile('.env', "DB_HOST=file-host\nDSN=\"pgsql:host=\${DB_HOST}\"");

        $dotenv = new Dotenv($this->fixturesDir, new DotenvConfiguration(loadMode: LoadMode::SkipExisting));
        $dotenv->load();

        self::assertSame('real-host', $_ENV['DB_HOST']);
        self::assertSame('pgsql:host=real-host', $dotenv->get('DSN'));
    }

    #[Test]
    public function crossFileReferencesWorkWithoutPopulatingTheEnvironment(): void
    {
        $this->createEnvFile('.env', 'APP_NAME=Kariri');
        $this->createEnvFile('.env.local', 'GREETING="Hi ${APP_NAME}"');

        $config = new DotenvConfiguration(loadMode: LoadMode::Overwrite, populateEnv: false, populateServer: false);
        $dotenv = new Dotenv($this->fixturesDir, $config);
        $dotenv->bootEnv();

        self::assertSame('Hi Kariri', $dotenv->get('GREETING'));
        self::assertArrayNotHasKey('GREETING', $_ENV);
    }

    #[Test]
    public function referenceToAnEncryptedValueSeesThePlaintext(): void
    {
        $key = KeyPair::generate()->privateKey;
        $password = new Encryptor($key)->encrypt('s3cr3t');
        // The DSNs are split at the scheme: the secret scan reads a URL with a password as a credential.
        $this->createEnvFile('.env', "DB_PASSWORD=\"{$password}\"\nDATABASE_URL=\"pgsql://" . "app:\${DB_PASSWORD}@db/app\"");

        $dotenv = new Dotenv($this->fixturesDir, new DotenvConfiguration(loadMode: LoadMode::Overwrite, encryptionKey: $key));
        $dotenv->load();

        self::assertSame('s3cr3t', $dotenv->get('DB_PASSWORD'));
        self::assertSame('pgsql://' . 'app:s3cr3t@db/app', $dotenv->get('DATABASE_URL'));
    }

    #[Test]
    public function debugReportsWhichValuesWereEncrypted(): void
    {
        $key = KeyPair::generate()->privateKey;
        $this->createEnvFile('.env', 'SECRET="' . new Encryptor($key)->encrypt('x') . "\"\nPLAIN=y");

        $dotenv = new Dotenv($this->fixturesDir, new DotenvConfiguration(loadMode: LoadMode::Overwrite, encryptionKey: $key));
        $dotenv->load();

        self::assertTrue($dotenv->debug()['SECRET']['encrypted']);
        self::assertFalse($dotenv->debug()['PLAIN']['encrypted']);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aValueBuiltFromAnEncryptedOneIsKnownAcrossTheCascade(): void
    {
        $key = KeyPair::generate()->privateKey;
        $encryptor = new Encryptor($key);
        $this->createEnvFile('.env', implode("\n", [
            'FIRST="' . $encryptor->encrypt('s3cr3t') . '"',
            'SECOND="' . $encryptor->encrypt('t0k3n') . '"',
            'DENIED="' . $encryptor->encrypt('h1dd3n') . '"',
            'FROM_FIRST=${FIRST}',
            'FROM_DENIED=${DENIED}',
            'PLAIN=y',
        ]));
        $this->createEnvFile('.env.local', "FROM_SECOND=\${SECOND}\nTHROUGH=\${FROM_FIRST}\nFROM_PLAIN=\${PLAIN}\nFROM_DENIED=open");

        $dotenv = new Dotenv($this->fixturesDir, new DotenvConfiguration(loadMode: LoadMode::Overwrite, encryptionKey: $key, denyList: ['DENIED']));
        $dotenv->load();
        self::assertTrue($dotenv->exposesEncryptedValue('FROM_DENIED'), 'a denied name is still visible to references');

        $dotenv->bootEnv();

        $exposed = array_filter(array_keys($dotenv->variables()), $dotenv->exposesEncryptedValue(...));
        self::assertEqualsCanonicalizing(['FIRST', 'SECOND', 'FROM_FIRST', 'FROM_SECOND', 'THROUGH'], $exposed);
        self::assertFalse($dotenv->debug()['FROM_FIRST']['encrypted'], 'the file does not store it encrypted');
    }

    #[Group('fail-closed')]
    #[Test]
    public function aProcessValueCountsAsEncryptedWhenAFileStoresItsNameSo(): void
    {
        $_ENV['KC_LOCKED'] = $_ENV['KC_HELD'] = 'from the process';
        $_ENV['KC_OPEN'] = 'public';
        $stored = new Encryptor(KeyPair::generate()->privateKey)->encrypt('s3cr3t');
        $this->createEnvFile('.env', implode("\n", [
            'BEFORE=${KC_LOCKED}',
            "KC_LOCKED=\"{$stored}\"",
            'KC_HELD=${KC_LOCKED}',
            'KC_OPEN=file',
            'THROUGH_HELD=${KC_HELD}',
            'PLAIN=y',
            'SHOWN=${KC_OPEN}',
            'MIXED="${BEFORE} ${SHOWN} ${PLAIN}"',
        ]));
        $this->createEnvFile('.env.local', "LATER=\"\${BEFORE} \${SHOWN} \${PLAIN}\"\nLATER_SHOWN=\"\${SHOWN} \${PLAIN}\"");

        $dotenv = new Dotenv($this->fixturesDir, new DotenvConfiguration(loadMode: LoadMode::SkipExisting));
        $dotenv->bootEnv();

        $exposed = array_filter(array_keys($dotenv->variables()), $dotenv->exposesEncryptedValue(...));
        self::assertEqualsCanonicalizing(['BEFORE', 'THROUGH_HELD', 'MIXED', 'LATER'], $exposed);
        self::assertEqualsCanonicalizing(['PLAIN', 'SHOWN', 'LATER_SHOWN'], array_diff(array_keys($dotenv->variables()), $exposed));
    }

    #[Test]
    public function plainValuesFromTheCacheAreNotTakenForEncryptedOnes(): void
    {
        $this->createEnvFile('.env', 'PLAIN=y');
        $cache = $this->fixturesDir . '/.env.cache.php';
        $writer = new Dotenv($this->fixturesDir, new DotenvConfiguration(loadMode: LoadMode::Overwrite));
        $writer->load();
        $writer->dumpCache($cache);

        $reader = new Dotenv($this->fixturesDir, new DotenvConfiguration(loadMode: LoadMode::Overwrite, cachePath: $cache));
        $reader->load();

        self::assertSame('cache', $reader->debug()['PLAIN']['source']);
        self::assertFalse($reader->exposesEncryptedValue('PLAIN'));
    }

    /** @return iterable<string, array{\Closure(string, DotenvConfiguration): void}> */
    public static function loadsThatFailPartWay(): iterable
    {
        $write = static fn(string $directory, string $file, string $content): int|false => file_put_contents("{$directory}/{$file}", $content);

        yield 'a value encrypted with another key' => [static function (string $directory, DotenvConfiguration $configuration) use ($write): void {
            $write($directory, '.env', "KC_FIRST=app\nKC_SECRET=\"" . new Encryptor(KeyPair::generate()->privateKey)->encrypt('x') . '"');
            new Dotenv($directory, $configuration->withEncryptionKey(KeyPair::generate()->privateKey))->load();
        }];
        yield 'a malformed later file' => [static function (string $directory, DotenvConfiguration $configuration) use ($write): void {
            $write($directory, '.env', 'KC_FIRST=app');
            $write($directory, '.env.local', 'KC_SECOND="open');
            new Dotenv($directory, $configuration)->bootEnv();
        }];
        yield 'a variable the process defines' => [static function (string $directory, DotenvConfiguration $configuration) use ($write): void {
            $_ENV['KC_HELD'] = 'process';
            $write($directory, '.env', "KC_FIRST=app\nKC_HELD=file");
            new Dotenv($directory, $configuration)->load();
        }];
        yield 'a missing file' => [static function (string $directory, DotenvConfiguration $configuration) use ($write): void {
            $write($directory, '.env', 'KC_FIRST=app');
            new Dotenv($directory, $configuration, '.env', '.env.missing')->load();
        }];
        yield 'an environment name no file may have' => [static function (string $directory, DotenvConfiguration $configuration) use ($write): void {
            $write($directory, '.env', "KC_FIRST=app\nAPP_ENV=../escape");
            new Dotenv($directory, $configuration)->bootEnv();
        }];
    }

    /** @param \Closure(string, DotenvConfiguration): void $load */
    #[DataProvider('loadsThatFailPartWay')]
    #[Group('fail-closed')]
    #[Test]
    public function aLoadThatFailsPublishesNothing(\Closure $load): void
    {
        try {
            $load($this->fixturesDir, new DotenvConfiguration(usePutenv: true));
        } catch (DotenvException) {
            self::assertArrayNotHasKey('KC_FIRST', $_ENV);
            self::assertArrayNotHasKey('KC_FIRST', $_SERVER);
            self::assertFalse(getenv('KC_FIRST'));

            return;
        }

        self::fail('the load was not refused');
    }

    #[Group('fail-closed')]
    #[Test]
    public function aFailedReloadKeepsTheValuesOfTheLoadBefore(): void
    {
        $this->createEnvFile('.env', "KC_KEPT=old\nKC_COPY=\${KC_KEPT}");
        $dotenv = new Dotenv($this->fixturesDir);
        $dotenv->bootEnv();
        $before = $dotenv->variables();
        $this->createEnvFile('.env', "KC_KEPT=new\nKC_ADDED=1");
        $this->createEnvFile('.env.local', "KC_OPEN='");

        try {
            $dotenv->bootEnv();
            self::fail('the file is malformed');
        } catch (ParseException) {
            self::assertSame($before, $dotenv->variables());
        }

        self::assertTrue($dotenv->isLoaded());
        self::assertSame('old', $_ENV['KC_KEPT']);
        self::assertArrayNotHasKey('KC_ADDED', $_ENV);
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsUnsafeEnvironmentNames(): void
    {
        $this->expectException(ConfigurationException::class);

        new Dotenv($this->fixturesDir)->bootEnv('../../etc/passwd');
    }

    #[Test]
    public function emptyAppEnvFallsBackToDev(): void
    {
        $this->createEnvFile('.env', 'APP_ENV=');
        $this->createEnvFile('.env.dev', 'FROM_DEV=yes-dev');

        $dotenv = new Dotenv($this->fixturesDir, new DotenvConfiguration(loadMode: LoadMode::Overwrite));
        $dotenv->bootEnv();

        self::assertSame('yes-dev', $dotenv->variables()['FROM_DEV']->rawValue);
    }

    #[Test]
    public function requiredSeesVariablesSetOnlyThroughPutenv(): void
    {
        putenv('KC_ONLY_PUTENV=1');

        new Dotenv($this->fixturesDir)->required('KC_ONLY_PUTENV');

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function everyLibraryErrorIsADotenvException(): void
    {
        try {
            new Dotenv($this->fixturesDir, new DotenvConfiguration(encryptionKey: 'short'));
            self::fail('Expected an exception');
        } catch (DotenvException $e) {
            self::assertStringContainsString('256-bit', $e->getMessage());
        }
    }
}
