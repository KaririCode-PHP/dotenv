<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Unit\Core\Cache;

use KaririCode\Dotenv\Core\Cache\CacheSnapshot;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CacheSnapshotTest extends TestCase
{
    /** @return iterable<string, array{bool, string|null, string|null, bool}> encrypted, the key that wrote it, the key of the load, and whether the load can read it */
    public static function keys(): iterable
    {
        yield 'plain values and no key' => [false, null, null, true];
        yield 'plain values and a key' => [false, null, 'f7e8d9c0', true];
        yield 'the key that wrote it' => [true, 'f7e8d9c0', 'f7e8d9c0', true];
        yield 'another key' => [true, 'f7e8d9c0', 'a1b2c3d4', false];
        yield 'encrypted values and no key' => [true, 'f7e8d9c0', null, false];
        yield 'a snapshot that does not name its key' => [true, null, 'f7e8d9c0', false];
        yield 'no key on either side' => [true, null, null, false];
    }

    #[DataProvider('keys')]
    #[Group('fail-closed')]
    #[Test]
    public function encryptedValuesOpenOnlyWithTheKeyThatWroteThem(bool $encrypted, ?string $writer, ?string $reader, bool $opens): void
    {
        $snapshot = new CacheSnapshot(
            strategy: CacheSnapshot::STRATEGY_LOAD,
            environment: null,
            requestedEnvironment: null,
            sources: [],
            variables: [],
            encrypted: $encrypted,
            keyId: $writer,
        );

        self::assertSame($opens, $snapshot->opensWith($reader));
    }
}
