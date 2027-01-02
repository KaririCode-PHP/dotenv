<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Unit\Core\Security;

use KaririCode\Dotenv\Core\Security\Encryptor;
use KaririCode\Dotenv\Core\Security\KeyPair;
use KaririCode\Dotenv\Exception\ConfigurationException;
use KaririCode\Dotenv\Exception\EncryptionException;
use KaririCode\Dotenv\Exception\EnvCode;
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

    /** In both forms of the key. */
    #[Test]
    public function theKeyHasTheIdentifierOfItsKeyPair(): void
    {
        $identifier = KeyPair::fromPrivateKey($this->hexKey)->publicId;

        self::assertSame($identifier, new Encryptor($this->hexKey)->keyId());
        self::assertSame($identifier, new Encryptor((string) hex2bin($this->hexKey))->keyId());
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

    /**
     * After 127 calls PHP compiles the method, when `opcache.jit` is `tracing`. Before 8.4.29 and 8.5.14 the authentication tag was lost from
     * then on (php-src GH-25359). The JIT cannot be switched on in a running process, so the calls have one of their own.
     */
    #[Test]
    public function everyTextOpensAgainInAWorkerWithTheTracingJit(): void
    {
        $script = <<<'PHP'
            require $argv[1];
            $encryptor = new KaririCode\Dotenv\Core\Security\Encryptor(str_repeat('k', 32));
            for ($i = 0; $i < 300; ++$i) {
                if ($encryptor->decrypt($encryptor->encrypt("text {$i}")) !== "text {$i}") {
                    exit("text {$i} is another one");
                }
            }
            echo 'every text opens';
            PHP;
        $command = [PHP_BINARY];
        foreach (['opcache.enable_cli=1', 'opcache.jit=tracing', 'opcache.jit_buffer_size=16M', 'opcache.file_update_protection=0', 'pcov.enabled=0', 'xdebug.mode=off', 'max_execution_time=20'] as $option) {
            array_push($command, '-d', $option);
        }
        array_push($command, '-r', $script, dirname(__DIR__, 4) . '/vendor/autoload.php');

        $process = proc_open($command, [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($process);

        self::assertSame('every text opens', $output);
    }

    /** Two values that somebody swapped in the file were both accepted. */
    #[Group('fail-closed')]
    #[Test]
    public function aNamedValueOpensUnderItsNameOnly(): void
    {
        $stored = new Encryptor($this->hexKey)->encrypt('s3cr3t', 'DB_PASSWORD');

        self::assertStringStartsWith('encrypted:v2:', $stored);
        self::assertTrue(Encryptor::isEncrypted($stored));
        self::assertSame('s3cr3t', new Encryptor($this->hexKey)->decrypt($stored, 'DB_PASSWORD'));

        foreach (['API_KEY', 'db_password', '', null] as $name) {
            try {
                new Encryptor($this->hexKey)->decrypt($stored, $name);
                self::fail('another name opened the value');
            } catch (EncryptionException $refused) {
                self::assertSame(EnvCode::DecryptionFailed, $refused->errorCode);
            }
        }
    }

    /** The prefix is not encrypted: without it the value is not that of an earlier release. */
    #[Group('fail-closed')]
    #[Test]
    public function aNamedValueCannotPassForAnUnnamedOne(): void
    {
        $stored = str_replace('encrypted:v2:', 'encrypted:', new Encryptor($this->hexKey)->encrypt('s3cr3t', 'DB_PASSWORD'));

        $this->expectExceptionObject(EncryptionException::decryptionFailed());
        new Encryptor($this->hexKey)->decrypt($stored, 'DB_PASSWORD');
    }

    #[Test]
    public function aValueOfAnEarlierReleaseOpensUnderAnyName(): void
    {
        self::assertSame('s3cr3t', new Encryptor($this->hexKey)->decrypt(new Encryptor($this->hexKey)->encrypt('s3cr3t'), 'DB_PASSWORD'));
    }
}
