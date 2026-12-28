<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Unit\Core;

use KaririCode\Dotenv\Core\DotenvParser;
use KaririCode\Dotenv\Core\InterpolationContext;
use KaririCode\Dotenv\Exception\ParseException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DotenvParserTest extends TestCase
{
    private DotenvParser $parser;

    protected function setUp(): void
    {
        $this->parser = new DotenvParser();
    }

    // ── Basic Parsing ────────────────────────────────────────────────────

    #[Test]
    public function parsesSimpleKeyValue(): void
    {
        $result = $this->parser->parse("FOO=bar\nBAZ=qux");

        self::assertSame(['FOO' => 'bar', 'BAZ' => 'qux'], $result);
    }

    #[Test]
    public function skipsEmptyLines(): void
    {
        $result = $this->parser->parse("FOO=bar\n\n\nBAZ=qux\n");

        self::assertSame(['FOO' => 'bar', 'BAZ' => 'qux'], $result);
    }

    #[Test]
    public function skipsCommentLines(): void
    {
        $result = $this->parser->parse("# This is a comment\nFOO=bar\n# Another comment\nBAZ=qux");

        self::assertSame(['FOO' => 'bar', 'BAZ' => 'qux'], $result);
    }

    #[Test]
    public function stripsExportPrefix(): void
    {
        $result = $this->parser->parse("export FOO=bar\nexport BAZ=qux");

        self::assertSame(['FOO' => 'bar', 'BAZ' => 'qux'], $result);
    }

    #[Test]
    public function emptyValueForBareKey(): void
    {
        $result = $this->parser->parse('FOO=');

        self::assertSame(['FOO' => ''], $result);
    }

    // ── Quoted Values ────────────────────────────────────────────────────

    #[Test]
    public function parsesDoubleQuotedValues(): void
    {
        $result = $this->parser->parse('FOO="hello world"');

        self::assertSame(['FOO' => 'hello world'], $result);
    }

    #[Test]
    public function parsesSingleQuotedValues(): void
    {
        $result = $this->parser->parse("FOO='hello world'");

        self::assertSame(['FOO' => 'hello world'], $result);
    }

    #[Test]
    public function singleQuotesAreRawLiteral(): void
    {
        $result = $this->parser->parse("FOO='hello \$BAR \${BAZ}'");

        self::assertSame(['FOO' => 'hello $BAR ${BAZ}'], $result);
    }

    #[Test]
    public function doubleQuotedEscapeSequences(): void
    {
        $result = $this->parser->parse('FOO="hello\nworld\ttab"');

        self::assertSame(['FOO' => "hello\nworld\ttab"], $result);
    }

    #[Test]
    public function doubleQuotedEscapedQuote(): void
    {
        $result = $this->parser->parse('FOO="say \"hello\""');

        self::assertSame(['FOO' => 'say "hello"'], $result);
    }

    #[Group('fail-closed')]
    #[Test]
    public function unterminatedDoubleQuoteThrows(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('Unterminated');

        $this->parser->parse('FOO="unterminated');
    }

    #[Group('fail-closed')]
    #[Test]
    public function unterminatedSingleQuoteThrows(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('Unterminated');

        $this->parser->parse("FOO='unterminated");
    }

    // ── Inline Comments ──────────────────────────────────────────────────

    #[Test]
    public function stripsInlineComments(): void
    {
        $result = $this->parser->parse('FOO=bar # this is a comment');

        self::assertSame(['FOO' => 'bar'], $result);
    }

    #[Test]
    public function hashInsideQuotesIsNotComment(): void
    {
        $result = $this->parser->parse('FOO="bar # not a comment"');

        self::assertSame(['FOO' => 'bar # not a comment'], $result);
    }

    // ── Variable Interpolation ───────────────────────────────────────────

    #[Test]
    public function expandsBraceVariables(): void
    {
        $result = $this->parser->parse("FOO=hello\nBAR=\${FOO} world");

        self::assertSame(['FOO' => 'hello', 'BAR' => 'hello world'], $result);
    }

    #[Test]
    public function expandsBareVariables(): void
    {
        $result = $this->parser->parse("FOO=hello\nBAR=\$FOO world");

        self::assertSame(['FOO' => 'hello', 'BAR' => 'hello world'], $result);
    }

    #[Test]
    public function expandsVariablesInDoubleQuotes(): void
    {
        $result = $this->parser->parse("APP=KaririCode\nGREET=\"Welcome to \${APP}\"");

        self::assertSame(['APP' => 'KaririCode', 'GREET' => 'Welcome to KaririCode'], $result);
    }

    #[Test]
    public function defaultValueSyntax(): void
    {
        $result = $this->parser->parse('FOO=${UNDEFINED:-fallback}');

        self::assertSame(['FOO' => 'fallback'], $result);
    }

    #[Test]
    public function defaultValueIgnoredWhenDefined(): void
    {
        $result = $this->parser->parse("VAR=hello\nFOO=\${VAR:-fallback}");

        self::assertSame(['VAR' => 'hello', 'FOO' => 'hello'], $result);
    }

    #[Test]
    public function alternateSyntaxUsesAlternateWhenDefined(): void
    {
        $result = $this->parser->parse("HOST=redis.local\nHAS_CACHE=\${HOST:+yes}");

        self::assertSame([
            'HOST' => 'redis.local',
            'HAS_CACHE' => 'yes',
        ], $result);
    }

    #[Test]
    public function alternateSyntaxReturnsEmptyWhenUndefined(): void
    {
        $result = $this->parser->parse('CACHE=${UNDEFINED_HOST:+redis://fallback}');

        self::assertSame(['CACHE' => ''], $result);
    }

    #[Test]
    public function alternateSyntaxReturnsEmptyWhenEmpty(): void
    {
        $result = $this->parser->parse("HOST=\nHAS_CACHE=\${HOST:+yes}");

        self::assertSame(['HOST' => '', 'HAS_CACHE' => ''], $result);
    }

    #[Test]
    public function undefinedVariableResolvesToEmpty(): void
    {
        $result = $this->parser->parse('FOO=$NONEXISTENT');

        self::assertSame(['FOO' => ''], $result);
    }

    // ── Multiline Values ─────────────────────────────────────────────────

    #[Test]
    public function multilineDoubleQuotedValue(): void
    {
        $content = "FOO=\"line1\nline2\nline3\"";
        $result = $this->parser->parse($content);

        self::assertSame(['FOO' => "line1\nline2\nline3"], $result);
    }

    // ── Strict Name Validation ───────────────────────────────────────────

    #[Group('fail-closed')]
    #[Test]
    public function strictNamesRejectsLowercase(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('Invalid variable name');

        $this->parser->parse('foo_bar=value', '.env', strictNames: true);
    }

    #[Test]
    public function strictNamesAcceptsUppercase(): void
    {
        $result = $this->parser->parse('FOO_BAR=value', '.env', strictNames: true);

        self::assertSame(['FOO_BAR' => 'value'], $result);
    }

    #[Test]
    public function nonStrictAcceptsLowercase(): void
    {
        $result = $this->parser->parse('foo_bar=value', '.env', strictNames: false);

        self::assertSame(['foo_bar' => 'value'], $result);
    }

    // ── Edge Cases ───────────────────────────────────────────────────────

    #[Test]
    public function emptyContent(): void
    {
        $result = $this->parser->parse('');

        self::assertSame([], $result);
    }

    #[Test]
    public function commentOnlyContent(): void
    {
        $result = $this->parser->parse("# Just comments\n# Nothing else");

        self::assertSame([], $result);
    }

    #[Test]
    public function valueWithEqualsSign(): void
    {
        $result = $this->parser->parse('CONNECTION=postgresql://user:pw@host/db?sslmode=require');

        self::assertSame(['CONNECTION' => 'postgresql://user:pw@host/db?sslmode=require'], $result);
    }

    #[Test]
    public function windowsLineEndings(): void
    {
        $result = $this->parser->parse("FOO=bar\r\nBAZ=qux\r\n");

        self::assertSame(['FOO' => 'bar', 'BAZ' => 'qux'], $result);
    }

    #[Test]
    public function valueWithSpacesUnquoted(): void
    {
        $result = $this->parser->parse('FOO=hello world');

        self::assertSame(['FOO' => 'hello world'], $result);
    }

    #[Test]
    public function escapedDollarInDoubleQuotes(): void
    {
        $result = $this->parser->parse('PRICE="\\$100"');

        self::assertSame(['PRICE' => '$100'], $result);
    }

    // ── Regression: Escaping & Single-Pass Expansion ─────────────────────

    #[Test]
    public function escapedDollarInDoubleQuotesIsNeverInterpolated(): void
    {
        $result = $this->parser->parse("HOME_DIR=/root\nPRICE=\"costs \\\$HOME_DIR\"");

        self::assertSame('costs $HOME_DIR', $result['PRICE']);
    }

    #[Test]
    public function referencedValueContainingDollarIsInsertedVerbatim(): void
    {
        $result = $this->parser->parse("PASSWORD='pa\$word'\nDSN=\"user:\${PASSWORD}@host\"");

        self::assertSame('user:pa$word@host', $result['DSN']);
    }

    #[Test]
    public function defaultOperandIsLiteralText(): void
    {
        $result = $this->parser->parse("HOME_DIR=/root\nA=\${UNSET_KC:-\$HOME_DIR}\nB=\${UNSET_KC:-\${HOME_DIR}}");

        self::assertSame('$HOME_DIR', $result['A']);
        self::assertSame('${HOME_DIR}', $result['B']);
    }

    #[Test]
    public function contentContainingThePlaceholderTokenIsSafe(): void
    {
        $result = $this->parser->parse("RAW='\0kc-dollar\0'\nA=\"p\\\$q\"");

        self::assertSame("\0kc-dollar\0", $result['RAW']);
        self::assertSame('p$q', $result['A']);
    }

    // ── Interpolation Context ────────────────────────────────────────────

    #[Test]
    public function lockedValuesWinOverSameFileDefinitions(): void
    {
        $context = new InterpolationContext(locked: ['DB_HOST' => 'real-host']);

        $result = $this->parser->parse("DB_HOST=file-host\nDSN=pgsql:host=\${DB_HOST}", context: $context);

        self::assertSame('file-host', $result['DB_HOST']);
        self::assertSame('pgsql:host=real-host', $result['DSN']);
    }

    #[Test]
    public function inheritedValuesAreVisibleButSameFileWins(): void
    {
        $context = new InterpolationContext(inherited: ['APP_NAME' => 'Kariri', 'REGION' => 'eu']);

        $result = $this->parser->parse("REGION=us\nLABEL=\"\${APP_NAME}-\${REGION}\"", context: $context);

        self::assertSame('Kariri-us', $result['LABEL']);
    }

    #[Test]
    public function valueFilterAppliesToSameFileReferencesOnly(): void
    {
        $context = new InterpolationContext(valueFilter: static fn(string $v): string => strtoupper($v));

        $result = $this->parser->parse("SECRET=abc\nURL=\"x:\${SECRET}\"", context: $context);

        self::assertSame('abc', $result['SECRET']);
        self::assertSame('x:ABC', $result['URL']);
    }
}
