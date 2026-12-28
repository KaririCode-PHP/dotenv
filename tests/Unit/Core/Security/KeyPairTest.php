<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Unit\Core\Security;

use KaririCode\Dotenv\Exception\ConfigurationException;
use KaririCode\Dotenv\Core\Security\KeyPair;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class KeyPairTest extends TestCase
{
    #[Test]
    public function generateProducesValidKeyPair(): void
    {
        $kp = KeyPair::generate();

        self::assertSame(64, strlen($kp->privateKey));
        self::assertTrue(ctype_xdigit($kp->privateKey));
        self::assertSame(8, strlen($kp->publicId));
    }

    #[Test]
    public function generateProducesUniqueKeys(): void
    {
        $kp1 = KeyPair::generate();
        $kp2 = KeyPair::generate();

        self::assertNotSame($kp1->privateKey, $kp2->privateKey);
    }

    #[Test]
    public function fromPrivateKeyReconstitutes(): void
    {
        $original = KeyPair::generate();
        $restored = KeyPair::fromPrivateKey($original->privateKey);

        self::assertSame($original->privateKey, $restored->privateKey);
        self::assertSame($original->publicId, $restored->publicId);
    }

    #[Group('fail-closed')]
    #[Test]
    public function fromPrivateKeyRejectsInvalidLength(): void
    {
        $this->expectException(ConfigurationException::class);

        KeyPair::fromPrivateKey('abcdef');
    }

    #[Group('fail-closed')]
    #[Test]
    public function fromPrivateKeyRejectsNonHex(): void
    {
        $this->expectException(ConfigurationException::class);

        KeyPair::fromPrivateKey(str_repeat('g', 64));
    }

    #[Test]
    public function generatedKeyWorksWithEncryptor(): void
    {
        $kp = KeyPair::generate();
        $encryptor = new \KaririCode\Dotenv\Core\Security\Encryptor($kp->privateKey);

        $encrypted = $encryptor->encrypt('test-value');
        self::assertSame('test-value', $encryptor->decrypt($encrypted));
    }
}
