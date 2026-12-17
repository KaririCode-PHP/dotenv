<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Unit\Core\Processor;

use KaririCode\Dotenv\Exception\ConfigurationException;
use KaririCode\Dotenv\Exception\ConversionException;
use KaririCode\Dotenv\Core\Processor\Base64DecodeProcessor;
use KaririCode\Dotenv\Core\Processor\CsvToArrayProcessor;
use KaririCode\Dotenv\Core\Processor\TrimProcessor;
use KaririCode\Dotenv\Core\Processor\UrlNormalizerProcessor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProcessorTest extends TestCase
{
    // ── CsvToArrayProcessor ──────────────────────────────────────────────

    #[Test]
    public function csvToArraySplitsCommaDelimited(): void
    {
        $processor = new CsvToArrayProcessor();
        $raw = '192.168.1.1, 10.0.0.1, 172.16.0.1';

        self::assertSame(
            ['192.168.1.1', '10.0.0.1', '172.16.0.1'],
            $processor->process($raw, $raw),
        );
    }

    #[Test]
    public function csvToArrayReturnsEmptyForBlank(): void
    {
        $processor = new CsvToArrayProcessor();

        self::assertSame([], $processor->process('', ''));
        self::assertSame([], $processor->process('   ', '   '));
    }

    #[Test]
    public function csvToArrayWithCustomSeparator(): void
    {
        $processor = new CsvToArrayProcessor(separator: '|');
        $raw = 'a|b|c';

        self::assertSame(
            ['a', 'b', 'c'],
            $processor->process($raw, $raw),
        );
    }

    // ── Base64DecodeProcessor ────────────────────────────────────────────

    #[Test]
    public function base64DecodeProcessesValidInput(): void
    {
        $processor = new Base64DecodeProcessor();
        $encoded = base64_encode('secret-key');

        self::assertSame('secret-key', $processor->process($encoded, $encoded));
    }

    #[Test]
    public function base64DecodeThrowsOnInvalidInput(): void
    {
        $processor = new Base64DecodeProcessor();

        $this->expectException(ConversionException::class);
        $this->expectExceptionMessage('Invalid base64');

        $processor->process('!!!invalid!!!', '!!!invalid!!!');
    }

    // ── TrimProcessor ────────────────────────────────────────────────────

    #[Test]
    public function trimRemovesWhitespace(): void
    {
        $processor = new TrimProcessor();
        $raw = "  hello\t\n";

        self::assertSame('hello', $processor->process($raw, $raw));
    }

    #[Test]
    public function trimWithCustomCharacters(): void
    {
        $processor = new TrimProcessor(characters: '/');

        self::assertSame('path', $processor->process('/path/', '/path/'));
    }

    // ── UrlNormalizerProcessor ───────────────────────────────────────────

    #[Test]
    public function urlNormalizerAddsTrailingSlash(): void
    {
        $processor = new UrlNormalizerProcessor();
        $raw = 'https://api.example.com';

        self::assertSame('https://api.example.com/', $processor->process($raw, $raw));
    }

    #[Test]
    public function urlNormalizerPreservesExistingSlash(): void
    {
        $processor = new UrlNormalizerProcessor();
        $raw = 'https://api.example.com/';

        self::assertSame('https://api.example.com/', $processor->process($raw, $raw));
    }

    #[Test]
    public function urlNormalizerRemovesDoubleSlash(): void
    {
        $processor = new UrlNormalizerProcessor();
        $raw = 'https://api.example.com//';

        self::assertSame('https://api.example.com/', $processor->process($raw, $raw));
    }

    #[Test]
    public function csvToArrayRejectsAnEmptySeparator(): void
    {
        $this->expectException(ConfigurationException::class);

        new CsvToArrayProcessor(separator: '');
    }
}
