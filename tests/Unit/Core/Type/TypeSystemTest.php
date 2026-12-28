<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Unit\Core\Type;

use KaririCode\Dotenv\Contract\TypeCaster;
use KaririCode\Dotenv\Contract\TypeDetector;
use KaririCode\Dotenv\Enum\ValueType;
use KaririCode\Dotenv\Exception\ConversionException;
use KaririCode\Dotenv\Core\Type\Caster\ArrayCaster;
use KaririCode\Dotenv\Core\Type\Caster\JsonCaster;
use KaririCode\Dotenv\Core\Type\TypeSystem;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TypeSystemTest extends TestCase
{
    private TypeSystem $typeSystem;

    protected function setUp(): void
    {
        $this->typeSystem = new TypeSystem();
    }

    // ── Null Detection ───────────────────────────────────────────────────

    #[Test]
    public function detectsNull(): void
    {
        self::assertSame(ValueType::Null, $this->typeSystem->detect('null'));
        self::assertSame(ValueType::Null, $this->typeSystem->detect('NULL'));
        self::assertSame(ValueType::Null, $this->typeSystem->detect('(null)'));
    }

    #[Test]
    public function emptyStringIsNotNull(): void
    {
        self::assertSame(ValueType::String, $this->typeSystem->detect(''));
        self::assertSame('', $this->typeSystem->resolve(''));
    }

    #[Test]
    public function castsNull(): void
    {
        self::assertNull($this->typeSystem->resolve('null'));
        self::assertNull($this->typeSystem->resolve('NULL'));
        self::assertNull($this->typeSystem->resolve('(null)'));
    }

    // ── Boolean Detection ────────────────────────────────────────────────

    #[Test]
    public function detectsBoolean(): void
    {
        self::assertSame(ValueType::Boolean, $this->typeSystem->detect('true'));
        self::assertSame(ValueType::Boolean, $this->typeSystem->detect('false'));
        self::assertSame(ValueType::Boolean, $this->typeSystem->detect('TRUE'));
        self::assertSame(ValueType::Boolean, $this->typeSystem->detect('FALSE'));
        self::assertSame(ValueType::Boolean, $this->typeSystem->detect('yes'));
        self::assertSame(ValueType::Boolean, $this->typeSystem->detect('no'));
        self::assertSame(ValueType::Boolean, $this->typeSystem->detect('on'));
        self::assertSame(ValueType::Boolean, $this->typeSystem->detect('off'));
    }

    #[Test]
    public function detectsBooleanMixedCase(): void
    {
        self::assertSame(ValueType::Boolean, $this->typeSystem->detect('True'));
        self::assertSame(ValueType::Boolean, $this->typeSystem->detect('False'));
        self::assertSame(ValueType::Boolean, $this->typeSystem->detect('Yes'));
        self::assertSame(ValueType::Boolean, $this->typeSystem->detect('No'));
        self::assertSame(ValueType::Boolean, $this->typeSystem->detect('On'));
        self::assertSame(ValueType::Boolean, $this->typeSystem->detect('Off'));
    }

    #[Test]
    public function castsBooleanTrue(): void
    {
        self::assertTrue($this->typeSystem->resolve('true'));
        self::assertTrue($this->typeSystem->resolve('TRUE'));
        self::assertTrue($this->typeSystem->resolve('yes'));
        self::assertTrue($this->typeSystem->resolve('on'));
        self::assertTrue($this->typeSystem->resolve('(true)'));
    }

    #[Test]
    public function castsBooleanFalse(): void
    {
        self::assertFalse($this->typeSystem->resolve('false'));
        self::assertFalse($this->typeSystem->resolve('FALSE'));
        self::assertFalse($this->typeSystem->resolve('no'));
        self::assertFalse($this->typeSystem->resolve('off'));
    }

    // ── Integer Detection ────────────────────────────────────────────────

    #[Test]
    public function detectsInteger(): void
    {
        self::assertSame(ValueType::Integer, $this->typeSystem->detect('42'));
        self::assertSame(ValueType::Integer, $this->typeSystem->detect('0'));
        self::assertSame(ValueType::Integer, $this->typeSystem->detect('-10'));
        self::assertSame(ValueType::Integer, $this->typeSystem->detect('+99'));
    }

    #[Test]
    public function castsInteger(): void
    {
        self::assertSame(42, $this->typeSystem->resolve('42'));
        self::assertSame(0, $this->typeSystem->resolve('0'));
        self::assertSame(-10, $this->typeSystem->resolve('-10'));
    }

    #[Test]
    public function anIntegerBeyondTheRangeOfPhpStaysTheTextItIs(): void
    {
        foreach (['99999999999999999999', '-99999999999999999999', '9223372036854775808', '+9223372036854775808', '0009223372036854775808'] as $value) {
            self::assertSame($value, $this->typeSystem->resolve($value));
        }

        self::assertSame(\PHP_INT_MAX, $this->typeSystem->resolve((string) \PHP_INT_MAX));
        self::assertSame(\PHP_INT_MIN, $this->typeSystem->resolve((string) \PHP_INT_MIN));
        self::assertSame([0, 0, 42, 42], array_map($this->typeSystem->resolve(...), ['000', '-0', '00042', '+42']));
    }

    // ── Float Detection ──────────────────────────────────────────────────

    #[Test]
    public function detectsFloat(): void
    {
        self::assertSame(ValueType::Float, $this->typeSystem->detect('3.14'));
        self::assertSame(ValueType::Float, $this->typeSystem->detect('-0.5'));
        self::assertSame(ValueType::Float, $this->typeSystem->detect('1e10'));
        self::assertSame(ValueType::Float, $this->typeSystem->detect('2.5E-3'));
    }

    #[Test]
    public function castsFloat(): void
    {
        self::assertSame(3.14, $this->typeSystem->resolve('3.14'));
        self::assertSame(-0.5, $this->typeSystem->resolve('-0.5'));
    }

    // ── JSON Detection ───────────────────────────────────────────────────

    #[Test]
    public function detectsJson(): void
    {
        self::assertSame(ValueType::Json, $this->typeSystem->detect('{"key": "value"}'));
        self::assertSame(ValueType::Json, $this->typeSystem->detect('{"nested": {"a": 1}}'));
    }

    #[Test]
    public function castsJson(): void
    {
        $result = $this->typeSystem->resolve('{"key": "value", "num": 42}');

        self::assertIsArray($result);
        self::assertSame('value', $result['key']);
        self::assertSame(42, $result['num']);
    }

    #[Test]
    public function invalidJsonNotDetected(): void
    {
        self::assertSame(ValueType::String, $this->typeSystem->detect('{invalid json}'));
    }

    // ── Array Detection ──────────────────────────────────────────────────

    #[Test]
    public function detectsArray(): void
    {
        self::assertSame(ValueType::Array, $this->typeSystem->detect('["a", "b", "c"]'));
        self::assertSame(ValueType::Array, $this->typeSystem->detect('[1, 2, 3]'));
    }

    #[Test]
    public function castsArray(): void
    {
        $result = $this->typeSystem->resolve('["item1", "item2"]');

        self::assertIsArray($result);
        self::assertSame(['item1', 'item2'], $result);
    }

    // ── String Fallback ──────────────────────────────────────────────────

    #[Test]
    public function fallsBackToString(): void
    {
        self::assertSame(ValueType::String, $this->typeSystem->detect('hello world'));
        self::assertSame(ValueType::String, $this->typeSystem->detect('/usr/local/bin'));
        self::assertSame(ValueType::String, $this->typeSystem->detect('https://kariricode.org'));
    }

    #[Test]
    public function stringValuesReturnedAsIs(): void
    {
        self::assertSame('hello world', $this->typeSystem->resolve('hello world'));
    }

    // ── Custom Detector/Caster ───────────────────────────────────────────

    #[Test]
    public function customDetectorIsRespected(): void
    {
        $customDetector = new class implements TypeDetector {
            public function priority(): int
            {
                return 999; // Highest priority
            }

            public function detect(string $value): ?ValueType
            {
                return str_starts_with($value, 'CUSTOM:') ? ValueType::String : null;
            }
        };

        $this->typeSystem->addDetector($customDetector);

        // Custom detector matches first, but returns String
        self::assertSame(ValueType::String, $this->typeSystem->detect('CUSTOM:42'));
    }

    #[Test]
    public function customCasterOverridesDefault(): void
    {
        $customCaster = new class implements TypeCaster {
            public function cast(string $value): int
            {
                return (int) $value * 100;
            }
        };

        $this->typeSystem->addCaster(ValueType::Integer, $customCaster);

        self::assertSame(4200, $this->typeSystem->resolve('42'));
    }

    // ── Casters Called Directly ──────────────────────────────────────────

    #[Test]
    public function arrayCasterRejectsJsonObjects(): void
    {
        $this->expectException(ConversionException::class);

        new ArrayCaster()->cast('{"a": 1}');
    }

    #[Test]
    public function jsonCasterRejectsScalarJson(): void
    {
        $this->expectException(ConversionException::class);

        new JsonCaster()->cast('"just a string"');
    }

    #[Test]
    public function malformedJsonStillFailsFast(): void
    {
        $this->expectException(\JsonException::class);

        new JsonCaster()->cast('{broken');
    }
}
