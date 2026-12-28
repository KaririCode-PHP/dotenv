<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Unit\Core\Security;

use KaririCode\Dotenv\Exception\ConfigurationException;
use KaririCode\Dotenv\Exception\EncryptionException;
use KaririCode\Dotenv\Core\Security\Encryptor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EncryptorTest extends TestCase
{
    private string $hexKey;

    protected function setUp(): void
    {
        $this->hexKey = bin2hex(random_bytes(32));
    }

    #[Test]
    public function encryptDecryptRoundTrip(): void
    {
        $encryptor = new Encryptor($this->hexKey);
        $plaintext = 'super-secret-database-password';

        $encrypted = $encryptor->encrypt($plaintext);
        $decrypted = $encryptor->decrypt($encrypted);

        self::assertSame($plaintext, $decrypted);
    }

    #[Test]
    public function encryptedValueHasPrefix(): void
    {
        $encryptor = new Encryptor($this->hexKey);
        $encrypted = $encryptor->encrypt('test');

        self::assertTrue(Encryptor::isEncrypted($encrypted));
        self::assertStringStartsWith('encrypted:', $encrypted);
    }

    #[Test]
    public function decryptReturnsPlaintextIfNotEncrypted(): void
    {
        $encryptor = new Encryptor($this->hexKey);
        $plaintext = 'just-a-regular-value';

        self::assertSame($plaintext, $encryptor->decrypt($plaintext));
    }

    #[Test]
    public function isEncryptedDetectsPrefix(): void
    {
        self::assertTrue(Encryptor::isEncrypted('encrypted:abc123'));
        self::assertFalse(Encryptor::isEncrypted('plain-value'));
        self::assertFalse(Encryptor::isEncrypted(''));
    }

    #[Test]
    public function differentNoncesProduceDifferentCiphertexts(): void
    {
        $encryptor = new Encryptor($this->hexKey);
        $plaintext = 'same-input';

        $enc1 = $encryptor->encrypt($plaintext);
        $enc2 = $encryptor->encrypt($plaintext);

        self::assertNotSame($enc1, $enc2);

        // Both decrypt to the same plaintext
        self::assertSame($plaintext, $encryptor->decrypt($enc1));
        self::assertSame($plaintext, $encryptor->decrypt($enc2));
    }

    #[Group('fail-closed')]
    #[Test]
    public function wrongKeyFailsDecryption(): void
    {
        $encryptor1 = new Encryptor($this->hexKey);
        $encrypted = $encryptor1->encrypt('secret');

        $wrongKey = bin2hex(random_bytes(32));
        $encryptor2 = new Encryptor($wrongKey);

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Decryption failed');

        $encryptor2->decrypt($encrypted);
    }

    /** @return iterable<string, array{int}> */
    public static function payloadBytes(): iterable
    {
        yield 'nonce' => [0];
        yield 'ciphertext' => [12];
        yield 'tag' => [-1];
    }

    #[DataProvider('payloadBytes')]
    #[Group('fail-closed')]
    #[Test]
    public function anAlteredPayloadIsRefusedWithTheRightKey(int $offset): void
    {
        $encryptor = new Encryptor($this->hexKey);
        $payload = (string) base64_decode(substr($encryptor->encrypt('secret'), strlen('encrypted:')), true);
        $payload[$offset] = $payload[$offset] ^ "\x01";

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('[ENV_2752]');

        $encryptor->decrypt('encrypted:' . base64_encode($payload));
    }

    #[Group('fail-closed')]
    #[Test]
    public function corruptedPayloadThrows(): void
    {
        $encryptor = new Encryptor($this->hexKey);

        $this->expectException(EncryptionException::class);

        $encryptor->decrypt('encrypted:' . base64_encode('short'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function invalidKeyLengthThrows(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('256-bit');

        new Encryptor('too-short');
    }

    #[Test]
    public function acceptsRawBinaryKey(): void
    {
        $rawKey = random_bytes(32);
        $encryptor = new Encryptor($rawKey);

        $encrypted = $encryptor->encrypt('binary-key-test');
        self::assertSame('binary-key-test', $encryptor->decrypt($encrypted));
    }

    #[Test]
    public function encryptsEmptyString(): void
    {
        $encryptor = new Encryptor($this->hexKey);

        $encrypted = $encryptor->encrypt('');
        self::assertSame('', $encryptor->decrypt($encrypted));
    }

    #[Test]
    public function encryptsUnicode(): void
    {
        $encryptor = new Encryptor($this->hexKey);
        $plaintext = 'Régua de cobrança — ICP-Brasil 🇧🇷';

        $encrypted = $encryptor->encrypt($plaintext);
        self::assertSame($plaintext, $encryptor->decrypt($encrypted));
    }

    #[Test]
    public function encryptsLargePayload(): void
    {
        $encryptor = new Encryptor($this->hexKey);
        $plaintext = str_repeat('A', 10_000);

        $encrypted = $encryptor->encrypt($plaintext);
        self::assertSame($plaintext, $encryptor->decrypt($encrypted));
    }
}
