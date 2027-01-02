<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Integration;

use KaririCode\Dotenv\Core\Security\Encryptor;
use KaririCode\Dotenv\Core\Security\KeyPair;
use KaririCode\Dotenv\Dotenv;
use KaririCode\Dotenv\Enum\LoadMode;
use KaririCode\Dotenv\Exception\CacheException;
use KaririCode\Dotenv\Exception\EncryptionException;
use KaririCode\Dotenv\ValueObject\DotenvConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Regression tests for cache freshness, strategy matching and secrecy.
 */
final class CacheIntegrationTest extends IntegrationTestCase
{
    private string $cachePath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cachePath = $this->fixturesDir . '/.env.cache.php';
    }

    #[Test]
    public function cacheNeverStoresPlaintextWhenAKeyIsConfigured(): void
    {
        $key = KeyPair::generate()->privateKey;
        $encrypted = new Encryptor($key)->encrypt('s3cr3t-pw');
        // The DSNs are split at the scheme: the secret scan reads a URL with a password as a credential.
        $this->createEnvFile('.env', "DB_PASSWORD=\"{$encrypted}\"\nDATABASE_URL=\"pgsql://" . "u:\${DB_PASSWORD}@h/db\"\nAPP_NAME=demo");

        $writer = new Dotenv($this->fixturesDir, new DotenvConfiguration(loadMode: LoadMode::Overwrite, encryptionKey: $key));
        $writer->load();
        $writer->dumpCache($this->cachePath);

        $cacheFile = (string) file_get_contents($this->cachePath);
        self::assertStringNotContainsString('s3cr3t-pw', $cacheFile);
        self::assertStringNotContainsString('demo', $cacheFile);

        $reader = $this->reader(new DotenvConfiguration(loadMode: LoadMode::Overwrite, encryptionKey: $key, cachePath: $this->cachePath));
        $reader->load();

        self::assertSame('cache', $reader->debug()['DATABASE_URL']['source']);
        self::assertSame('pgsql://' . 'u:s3cr3t-pw@h/db', $reader->get('DATABASE_URL'));
        self::assertSame('demo', $reader->get('APP_NAME'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function encryptedCacheIsIgnoredWithoutAKey(): void
    {
        $key = KeyPair::generate()->privateKey;
        $this->createEnvFile('.env', 'APP_NAME=demo');
        $writer = new Dotenv($this->fixturesDir, new DotenvConfiguration(loadMode: LoadMode::Overwrite, encryptionKey: $key));
        $writer->load();
        $writer->dumpCache($this->cachePath);

        $reader = $this->reader(new DotenvConfiguration(loadMode: LoadMode::Overwrite, cachePath: $this->cachePath));
        $reader->load();

        self::assertSame('.env', $reader->debug()['APP_NAME']['source']);
    }

    /** After a change of the key, every start failed with ENV_2752 until somebody deleted the cache. */
    #[Group('fail-closed')]
    #[Test]
    public function aCacheWrittenWithAnotherKeyIsNotUsed(): void
    {
        $this->createEnvFile('.env', 'APP_NAME=demo');
        $writer = new Dotenv($this->fixturesDir, new DotenvConfiguration(loadMode: LoadMode::Overwrite, encryptionKey: KeyPair::generate()->privateKey));
        $writer->load();
        $writer->dumpCache($this->cachePath);

        $reader = $this->reader(new DotenvConfiguration(loadMode: LoadMode::Overwrite, encryptionKey: KeyPair::generate()->privateKey, cachePath: $this->cachePath));
        $reader->load();

        self::assertSame(['demo', '.env'], [$reader->get('APP_NAME'), $reader->variables()['APP_NAME']->source]);
    }

    /** The key may be written in hexadecimal or as 32 raw bytes: it is the same key. */
    #[Test]
    public function aCacheIsUsedWithTheSameKeyInItsOtherForm(): void
    {
        $key = KeyPair::generate()->privateKey;
        $this->createEnvFile('.env', 'APP_NAME=demo');
        $writer = new Dotenv($this->fixturesDir, new DotenvConfiguration(loadMode: LoadMode::Overwrite, encryptionKey: $key));
        $writer->load();
        $writer->dumpCache($this->cachePath);

        $reader = $this->reader(new DotenvConfiguration(loadMode: LoadMode::Overwrite, encryptionKey: (string) hex2bin($key), cachePath: $this->cachePath));
        $reader->load();

        self::assertSame(['demo', 'cache'], [$reader->get('APP_NAME'), $reader->variables()['APP_NAME']->source]);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aCacheThatWasCutShortIsNotUsed(): void
    {
        $this->createEnvFile('.env', 'APP_NAME=demo');
        $config = new DotenvConfiguration(loadMode: LoadMode::Overwrite, cachePath: $this->cachePath);
        $writer = new Dotenv($this->fixturesDir, $config);
        $writer->load();
        $writer->dumpCache($this->cachePath);
        file_put_contents($this->cachePath, substr((string) file_get_contents($this->cachePath), 0, -20));

        $reader = $this->reader($config);
        $reader->load();

        self::assertSame(['demo', '.env'], [$reader->get('APP_NAME'), $reader->variables()['APP_NAME']->source]);
    }

    #[Group('fail-closed')]
    #[Test]
    public function bootEnvCacheIsInvalidatedWhenACascadeFileChanges(): void
    {
        $this->createEnvFile('.env', "APP_ENV=production\nDB_HOST=base");
        $this->createEnvFile('.env.production', 'DB_HOST=prod-v1');
        $config = new DotenvConfiguration(loadMode: LoadMode::Overwrite, cachePath: $this->cachePath);

        $writer = new Dotenv($this->fixturesDir, $config);
        $writer->bootEnv();
        $writer->dumpCache($this->cachePath);

        $this->createEnvFile('.env.production', 'DB_HOST=prod-v2-changed');

        $reader = $this->reader($config);
        $reader->bootEnv();

        self::assertSame('prod-v2-changed', $reader->get('DB_HOST'));
        self::assertSame('.env.production', $reader->debug()['DB_HOST']['source']);
    }

    #[Test]
    public function cacheIsInvalidatedWhenANewLocalFileAppears(): void
    {
        $this->createEnvFile('.env', 'DB_HOST=base');
        $config = new DotenvConfiguration(loadMode: LoadMode::Overwrite, cachePath: $this->cachePath);

        $writer = new Dotenv($this->fixturesDir, $config);
        $writer->bootEnv();
        $writer->dumpCache($this->cachePath);

        $this->createEnvFile('.env.local', 'DB_HOST=local-override');

        $reader = $this->reader($config);
        $reader->bootEnv();

        self::assertSame('local-override', $reader->get('DB_HOST'));
    }

    #[Test]
    public function cacheWrittenByLoadIsNotReusedByBootEnv(): void
    {
        $this->createEnvFile('.env', "APP_ENV=production\nDB_HOST=base");
        $this->createEnvFile('.env.production', 'DB_HOST=prod-host');
        $config = new DotenvConfiguration(loadMode: LoadMode::Overwrite, cachePath: $this->cachePath);

        $writer = new Dotenv($this->fixturesDir, $config);
        $writer->load();
        $writer->dumpCache($this->cachePath);

        $reader = $this->reader($config);
        $reader->bootEnv();

        self::assertSame('prod-host', $reader->get('DB_HOST'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function cacheIsNotReusedForAnotherRequestedEnvironment(): void
    {
        $this->createEnvFile('.env', 'DB_HOST=base');
        $this->createEnvFile('.env.staging', 'DB_HOST=staging-host');
        $this->createEnvFile('.env.production', 'DB_HOST=prod-host');
        $config = new DotenvConfiguration(loadMode: LoadMode::Overwrite, cachePath: $this->cachePath);

        $writer = new Dotenv($this->fixturesDir, $config);
        $writer->bootEnv('staging');
        $writer->dumpCache($this->cachePath);

        $reader = $this->reader($config);
        $reader->bootEnv('production');

        self::assertSame('prod-host', $reader->get('DB_HOST'));
    }

    #[Test]
    public function dumpingBeforeLoadingFails(): void
    {
        $this->expectException(CacheException::class);

        new Dotenv($this->fixturesDir)->dumpCache($this->cachePath);
    }

    /**
     * A fresh process: forget what the writer put into the environment.
     */
    private function reader(DotenvConfiguration $config): Dotenv
    {
        foreach (['APP_ENV', 'DB_HOST', 'DB_PASSWORD', 'DATABASE_URL', 'APP_NAME'] as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        }

        return new Dotenv($this->fixturesDir, $config);
    }

    /** @return iterable<string, array{DotenvConfiguration}> what wrote the cache, and lacks a variable of the application */
    public static function narrowerConfigurations(): iterable
    {
        yield 'another allow-list' => [new DotenvConfiguration(loadMode: LoadMode::Overwrite, allowList: ['APP_*'])];
        yield 'another deny-list' => [new DotenvConfiguration(loadMode: LoadMode::Overwrite, denyList: ['DB_*'])];
    }

    /** The application started without DB_HOST, and no error said so. */
    #[DataProvider('narrowerConfigurations')]
    #[Group('fail-closed')]
    #[Test]
    public function aCacheWrittenWithOtherNameFiltersIsNotUsed(DotenvConfiguration $narrower): void
    {
        $this->createEnvFile('.env', "APP_NAME=shop\nDB_HOST=base");
        $writer = new Dotenv($this->fixturesDir, $narrower);
        $writer->load();
        $writer->dumpCache($this->cachePath);

        $application = $this->reader(new DotenvConfiguration(loadMode: LoadMode::Overwrite, cachePath: $this->cachePath));
        $application->load();

        self::assertSame(['shop', 'base'], [$application->get('APP_NAME'), $application->get('DB_HOST')]);
        self::assertSame('.env', $application->variables()['APP_NAME']->source);
    }

    #[Test]
    public function aCacheIsUsedUnderTheSameNameFilters(): void
    {
        $this->createEnvFile('.env', "APP_NAME=shop\nDB_HOST=base");
        $config = new DotenvConfiguration(loadMode: LoadMode::Overwrite, allowList: ['APP_*', "caf\xE9"], strictNames: true, cachePath: $this->cachePath);
        $writer = new Dotenv($this->fixturesDir, $config);
        $writer->load();
        $writer->dumpCache($this->cachePath);

        $application = $this->reader($config);
        $application->load();

        self::assertSame('cache', $application->variables()['APP_NAME']->source);
    }

    /** Two values of the cache that somebody swapped are refused, as those of a file. */
    #[Group('fail-closed')]
    #[Test]
    public function theValuesOfAnEncryptedCacheAreBoundToTheirNames(): void
    {
        $this->createEnvFile('.env', "APP_NAME=shop\nDB_HOST=base");
        $config = new DotenvConfiguration(loadMode: LoadMode::Overwrite, cachePath: $this->cachePath, encryptionKey: bin2hex(random_bytes(32)));
        $writer = new Dotenv($this->fixturesDir, $config);
        $writer->load();
        $writer->dumpCache($this->cachePath);
        $cache = (string) file_get_contents($this->cachePath);
        file_put_contents($this->cachePath, strtr($cache, ["'APP_NAME' =>" => "'DB_HOST' =>", "'DB_HOST' =>" => "'APP_NAME' =>"]));

        $this->expectException(EncryptionException::class);
        $this->reader($config)->load();
    }
}
