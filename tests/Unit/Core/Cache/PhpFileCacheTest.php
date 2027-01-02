<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Unit\Core\Cache;

use KaririCode\Dotenv\Core\Cache\CacheSnapshot;
use KaririCode\Dotenv\Core\Cache\PhpFileCache;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PhpFileCacheTest extends TestCase
{
    private string $tempDir;
    private PhpFileCache $cache;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/kariricode_dotenv_cache_' . bin2hex(random_bytes(6));
        mkdir($this->tempDir, 0o777, true);
        $this->cache = new PhpFileCache();
    }

    protected function tearDown(): void
    {
        // scandir() also returns dotfiles (.env, .env.cache.php), which glob('*') skips
        foreach (array_diff((array) scandir($this->tempDir), ['.', '..']) as $entry) {
            unlink($this->tempDir . '/' . $entry);
        }

        rmdir($this->tempDir);
    }

    // ── Round Trip ───────────────────────────────────────────────────────

    #[Test]
    public function dumpAndLoadRoundTrip(): void
    {
        $source = $this->writeSource('.env', 'A=1');
        $path = $this->tempDir . '/.env.cache.php';
        $snapshot = new CacheSnapshot('bootEnv', 'production', null, [$source], ['A' => '1', 'B' => 'two'], false, 'filters');

        $this->cache->dump($path, $snapshot);
        $loaded = $this->cache->load($path);

        self::assertNotNull($loaded);
        self::assertSame('bootEnv', $loaded->strategy);
        self::assertSame('production', $loaded->environment);
        self::assertNull($loaded->requestedEnvironment);
        self::assertSame([$source], $loaded->sources);
        self::assertSame(['A' => '1', 'B' => 'two'], $loaded->variables);
        self::assertFalse($loaded->encrypted);
        self::assertSame('filters', $loaded->filters);
    }

    #[Test]
    public function dumpHandlesSpecialCharacters(): void
    {
        $variables = [
            'QUOTES' => "it's \"quoted\"",
            'BACKSLASH' => 'C:\\path\\to',
            'MULTILINE' => "line1\nline2",
            'PHP_TAG' => '<?php echo 1; ?>',
            'DOLLAR' => 'pa$word ${X}',
        ];

        $path = $this->tempDir . '/.env.cache.php';
        $this->cache->dump($path, new CacheSnapshot('load', null, null, [], $variables));

        self::assertSame($variables, $this->cache->load($path)?->variables);
    }

    #[Test]
    public function variableNamesCannotCollideWithMetadata(): void
    {
        $path = $this->tempDir . '/.env.cache.php';
        $variables = ['meta' => 'x', '__metadata' => 'y', 'variables' => 'z'];
        $this->cache->dump($path, new CacheSnapshot('load', null, null, [], $variables));

        self::assertSame($variables, $this->cache->load($path)?->variables);
    }

    #[Test]
    public function dumpLeavesNoTemporaryFiles(): void
    {
        $this->cache->dump($this->tempDir . '/.env.cache.php', new CacheSnapshot('load', null, null, [], ['A' => '1']));

        self::assertSame(['.env.cache.php'], array_values(array_diff((array) scandir($this->tempDir), ['.', '..'])));
    }

    // ── Staleness ────────────────────────────────────────────────────────

    #[Test]
    public function loadReturnsNullWhenFileMissing(): void
    {
        self::assertNull($this->cache->load($this->tempDir . '/nonexistent.php'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function loadReturnsNullWhenASourceChanges(): void
    {
        $source = $this->writeSource('.env.production', 'DB_HOST=v1');
        $path = $this->tempDir . '/.env.cache.php';
        $this->cache->dump($path, new CacheSnapshot('bootEnv', 'production', null, [$source], ['DB_HOST' => 'v1']));

        $this->writeSource('.env.production', 'DB_HOST=version-2');

        self::assertNull($this->cache->load($path));
    }

    #[Group('fail-closed')]
    #[Test]
    public function loadReturnsNullWhenAnAbsentSourceAppears(): void
    {
        $absent = $this->tempDir . '/.env.local';
        $path = $this->tempDir . '/.env.cache.php';
        $this->cache->dump($path, new CacheSnapshot('bootEnv', 'dev', null, [$absent], ['A' => '1']));

        $this->writeSource('.env.local', 'A=2');

        self::assertNull($this->cache->load($path));
    }

    #[Group('fail-closed')]
    #[Test]
    public function loadRejectsTheLegacyFormat(): void
    {
        $path = $this->tempDir . '/.env.cache.php';
        file_put_contents($path, "<?php return ['__metadata' => ['source_hash' => ''], 'A' => 'B'];");

        self::assertNull($this->cache->load($path));
    }

    #[Group('fail-closed')]
    #[Test]
    public function loadRejectsMalformedPayloads(): void
    {
        $path = $this->tempDir . '/.env.cache.php';

        file_put_contents($path, "<?php return 'not an array';");
        self::assertNull($this->cache->load($path));

        $this->cache->dump($path, new CacheSnapshot('load', null, null, [], ['A' => '1']));
        file_put_contents($path, str_replace("'A' => '1'", "'A' => 1", (string) file_get_contents($path)));
        self::assertNull($this->cache->load($path));
    }

    /** A copy that stopped half-way, or a file that lost its tail in a crash. */
    #[Group('fail-closed')]
    #[Test]
    public function aFileCutAtAnyByteIsIgnoredWithoutOutput(): void
    {
        $path = $this->tempDir . '/.env.cache.php';
        $this->cache->dump($path, new CacheSnapshot('load', null, null, [], ['A' => '1']));
        $content = (string) file_get_contents($path);
        $this->expectOutputString('');

        // The last two bytes are ";" and a line break; without the line break alone the file is complete.
        for ($length = 0; $length <= strlen($content) - 2; ++$length) {
            // One file per case: OPcache may keep a compiled file rewritten within a second.
            $cut = $this->tempDir . '/cut-' . $length . '.php';
            file_put_contents($cut, substr($content, 0, $length));

            self::assertNull($this->cache->load($cut), substr($content, 0, $length));
        }
    }

    // ── Clear ────────────────────────────────────────────────────────────

    #[Test]
    public function clearRemovesFile(): void
    {
        $path = $this->tempDir . '/.env.cache.php';
        $this->cache->dump($path, new CacheSnapshot('load', null, null, [], ['KEY' => 'value']));

        $this->cache->clear($path);

        self::assertFileDoesNotExist($path);
    }

    #[Test]
    public function clearSilentlyIgnoresMissingFile(): void
    {
        $this->cache->clear($this->tempDir . '/missing.php');

        self::assertFileDoesNotExist($this->tempDir . '/missing.php');
    }

    // ── Source Hash ──────────────────────────────────────────────────────

    #[Test]
    public function computeSourceHashIsDeterministic(): void
    {
        $source = $this->writeSource('.env', 'A=1');

        self::assertSame($this->cache->computeSourceHash([$source]), $this->cache->computeSourceHash([$source]));
    }

    #[Test]
    public function computeSourceHashDistinguishesAbsentFromEmptyFile(): void
    {
        $path = $this->tempDir . '/.env';
        $absent = $this->cache->computeSourceHash([$path]);

        touch($path);

        self::assertNotSame($absent, $this->cache->computeSourceHash([$path]));
    }

    private function writeSource(string $name, string $content): string
    {
        $path = $this->tempDir . '/' . $name;
        file_put_contents($path, $content);

        return $path;
    }

    /** @return iterable<string, array{array<string, int>, int}> the files and their modes, and the mode of the cache */
    public static function modesOfTheSources(): iterable
    {
        yield 'readable by everyone' => [['.env' => 0o644], 0o644];
        yield 'readable by a group' => [['.env' => 0o640], 0o640];
        yield 'one for the owner alone' => [['.env' => 0o644, '.env.local' => 0o600], 0o600];
        yield 'executable by mistake' => [['.env' => 0o755], 0o644];
        yield 'writable by a group' => [['.env' => 0o664], 0o644];
        yield 'one that nobody writes to' => [['.env' => 0o444], 0o644];
        yield 'no file at all' => [[], 0o600];
    }

    /**
     * Without a key the cache holds what the files hold, and it was created for everyone to read.
     *
     * @param array<string, int> $files
     */
    #[DataProvider('modesOfTheSources')]
    #[Group('fail-closed')]
    #[RequiresOperatingSystemFamily('Linux')]
    #[Test]
    public function theCacheIsReadableByWhoMayReadEveryFile(array $files, int $mode): void
    {
        $sources = [$this->tempDir . '/.env.absent'];
        foreach ($files as $name => $permissions) {
            $sources[] = $source = $this->writeSource($name, 'A=1');
            chmod($source, $permissions);
        }
        $path = $this->tempDir . '/.env.cache.php';

        $this->cache->dump($path, new CacheSnapshot('load', null, null, $sources, ['A' => '1']));

        self::assertSame($mode, (int) fileperms($path) & 0o777);
        self::assertSame(['A' => '1'], $this->cache->load($path)?->variables);
    }
}
