<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Unit\Core;

use KaririCode\Dotenv\Core\DotenvParser;
use KaririCode\Dotenv\Core\InterpolationContext;
use KaririCode\Dotenv\Core\ReferenceResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Which variables of a file count as built from an encrypted value, so that
 * the CLI masks them (SPEC-008 §4.1).
 */
final class ReferenceResolverTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function valuesThatReadAnEncryptedOne(): iterable
    {
        yield 'a braced reference' => ['X=${LOCKED}'];
        yield 'a bare reference' => ['X=$LOCKED'];
        yield 'before a plain one' => ['X="${LOCKED} ${OPEN}"'];
        yield 'after a plain one' => ['X="${OPEN} ${LOCKED}"'];
        yield 'before a plain one of an earlier file' => ['X="${LOCKED} ${EARLIER_OPEN}"'];
        yield 'with a default' => ['X=${LOCKED:-none}'];
        yield 'with an alternate' => ['X=${LOCKED:+present}'];
        yield 'through another variable' => ["STEP=\${LOCKED}\nX=\${STEP}"];
        yield 'before a plain one, through another variable' => ["STEP=\${LOCKED}\nX=\"\${STEP} \${OPEN}\""];
        yield 'from an earlier file' => ['X=${EARLIER_LOCKED}'];
        yield 'from an earlier file, before a plain one' => ['X="${EARLIER_LOCKED} ${EARLIER_OPEN}"'];
        yield 'on a continued line' => ["X=\"first\n\${LOCKED}\""];
    }

    #[DataProvider('valuesThatReadAnEncryptedOne')]
    #[Group('fail-closed')]
    #[Test]
    public function aValueThatReadAnEncryptedOneIsRecorded(string $assignment): void
    {
        self::assertArrayHasKey('X', $this->read($assignment)->derived);
    }

    /** @return iterable<string, array{string}> */
    public static function valuesThatReadNone(): iterable
    {
        yield 'no reference' => ['X=plain'];
        yield 'a plain reference' => ['X=${OPEN}'];
        yield 'a plain reference to an earlier file' => ['X=${EARLIER_OPEN}'];
        yield 'an unset name' => ['X=${KC_NOT_DEFINED}'];
        yield 'single quotes' => ["X='\${LOCKED}'"];
        yield 'after a variable that did' => ["OTHER=\${LOCKED}\nX=plain"];
        yield 'defined again without it' => ["X=\${LOCKED}\nX=plain"];
        yield 'the name was defined again as plain' => ["LOCKED=now-open\nX=\${LOCKED}"];
    }

    #[DataProvider('valuesThatReadNone')]
    #[Test]
    public function aValueThatReadNoneIsNotRecorded(string $assignment): void
    {
        self::assertArrayNotHasKey('X', $this->read($assignment)->derived);
    }

    private function read(string $assignment): ReferenceResolver
    {
        $references = new ReferenceResolver(
            new InterpolationContext(inherited: ['EARLIER_LOCKED' => 'secret', 'EARLIER_OPEN' => 'open']),
            ['EARLIER_LOCKED' => true],
        );
        new DotenvParser()->parseWith(
            content: "OPEN=open\nLOCKED=encrypted:payload\n" . $assignment,
            filePath: '.env',
            strictNames: false,
            references: $references,
        );

        return $references;
    }
}
