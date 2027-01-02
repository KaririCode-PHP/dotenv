<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Tests\Unit\Core;

use KaririCode\Dotenv\Core\ProcessEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What counts as a variable of the process, and that a header of the request
 * never does, wherever PHP puts it.
 */
final class ProcessEnvironmentTest extends TestCase
{
    private const string HEADERS = __DIR__ . '/../../Fixture/Environment/request_header.php';

    private const string FILTER = __DIR__ . '/../../Fixture/Environment/filtered_request.php';

    /** @var array<mixed> */
    private array $env = [];

    /** @var array<mixed> */
    private array $server = [];

    protected function setUp(): void
    {
        $this->env = $_ENV;
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_ENV = $this->env;
        $_SERVER = $this->server;
        putenv('KC_NAME');
        putenv('HTTP_KC_PORT');
    }

    /** A reference in a file reads the superglobals only, as the second value shows. */
    #[Test]
    public function aVariableIsReadFromEnvThenServerThenTheProcess(): void
    {
        self::assertSame([null, null, null], self::found('KC_NAME'));

        putenv('KC_NAME=process');
        self::assertSame(['process', null, 'process'], self::found('KC_NAME'));

        $_SERVER['KC_NAME'] = 'server';
        self::assertSame(['server', 'server', 'server'], self::found('KC_NAME'));

        $_ENV['KC_NAME'] = 'env';
        self::assertSame(['env', 'env', 'env'], self::found('KC_NAME'));
    }

    /** Code may put any value in a superglobal; `false` is one, and not the absence of the variable. */
    #[Test]
    public function aValueThatIsNoStringIsKeptAndNotListed(): void
    {
        $_ENV['KC_NAME'] = false;
        $process = new ProcessEnvironment();

        self::assertFalse($process->value('KC_NAME'));
        self::assertArrayNotHasKey('KC_NAME', $process->strings());
    }

    #[Group('fail-closed')]
    #[Test]
    public function aHeaderInTheServerSuperglobalIsNoVariable(): void
    {
        $_SERVER['HTTP_KC_PORT'] = 'header';

        self::assertSame([null, null, null], self::found('HTTP_KC_PORT'));

        putenv('HTTP_KC_PORT=process');

        self::assertSame(['process', 'process', 'process'], self::found('HTTP_KC_PORT'));
    }

    /** @return iterable<string, array{string}> */
    public static function headersInTheEnvSuperglobal(): iterable
    {
        yield 'as it was sent' => ['HTTP_KC_PORT'];
        yield 'with a dot in its name, which getenv() does not find' => ['HTTP_KC_DOT'];
        yield 'cut at a NUL byte' => ['HTTP_KC_CUT'];
    }

    /** PHP-FPM with "E" in variables_order, PHP's default without a php.ini. */
    #[DataProvider('headersInTheEnvSuperglobal')]
    #[Group('fail-closed')]
    #[RunInSeparateProcess]
    #[Test]
    public function aHeaderInTheEnvSuperglobalIsNoVariable(string $name): void
    {
        require self::HEADERS;
        $_ENV[$name] = 'header';

        self::assertSame([null, null, null], self::found($name));

        putenv($name . '=process');

        self::assertSame(['process', 'process', 'process'], self::found($name));
    }

    #[Group('fail-closed')]
    #[RunInSeparateProcess]
    #[Test]
    public function aHeaderThatAFilterMayHaveChangedIsNoVariable(): void
    {
        require self::HEADERS;
        require self::FILTER;
        $_ENV['HTTP_KC_PORT'] = 'header as the filter left it';
        $_ENV['HTTP_KC_ALONE'] = 'loader';

        self::assertSame([null, null, null], self::found('HTTP_KC_PORT'));
        self::assertSame(['loader', 'loader', 'loader'], self::found('HTTP_KC_ALONE'));
    }

    #[Group('fail-closed')]
    #[RunInSeparateProcess]
    #[Test]
    public function aHeaderDoesNotHideTheValueOfALoader(): void
    {
        require self::HEADERS;
        $_ENV['HTTP_KC_PORT'] = 'loader';
        $_SERVER['HTTP_KC_PORT'] = 'header';

        self::assertSame(['loader', 'loader', 'loader'], self::found('HTTP_KC_PORT'));
    }

    #[RunInSeparateProcess]
    #[Test]
    public function aVariableOfTheProcessMayHoldTheTextOfTheHeader(): void
    {
        require self::HEADERS;
        putenv('HTTP_KC_PORT=header');
        $_ENV['HTTP_KC_PORT'] = 'header';

        self::assertSame(['header', 'header', 'header'], self::found('HTTP_KC_PORT'));
    }

    /** @return array{mixed, mixed, mixed} what each of the three ways to read a variable finds */
    private static function found(string $name): array
    {
        $process = new ProcessEnvironment();

        return [$process->value($name), $process->superglobal($name), $process->strings()[$name] ?? null];
    }
}
