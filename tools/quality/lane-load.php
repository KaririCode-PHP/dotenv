<?php

declare(strict_types=1);

/**
 * Cachegrind lane: loading a file of 200 variables (Specification 4.8.1
 * §13.4). Loading runs once at boot under PHP-FPM, which is each request:
 * without the production cache it is most of what this package costs there.
 * Devkit passes the number of passes in $argv[1] and counts the instructions
 * of one steady pass. A pass loads the file five times with a new Dotenv; a
 * quarter of the values are quoted, a quarter refer to another variable. It
 * reads every value (E-094), and a run whose total differs from the expected
 * one fails (ADR-012).
 */

use KaririCode\Dotenv\Dotenv;
use KaririCode\Dotenv\Enum\LoadMode;
use KaririCode\Dotenv\ValueObject\DotenvConfiguration;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// loader, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_LOADS = 5;
const LANE_VARIABLES = 200;

$passes = (int) ($argv[1] ?? 1);

$lines = [];
$expected = 0;
for ($variable = 0; $variable < LANE_VARIABLES; ++$variable) {
    [$written, $value] = match ($variable % 4) {
        0 => ["host-{$variable}.internal", "host-{$variable}.internal"],
        1 => [(string) ($variable * 7), (string) ($variable * 7)],
        2 => ["\"a text with {$variable} words\" # a comment", "a text with {$variable} words"],
        default => ['https://${VARIABLE_0}/' . $variable, "https://host-0.internal/{$variable}"],
    };
    $lines[] = "VARIABLE_{$variable}={$written}";
    $expected += strlen($value);
}

$directory = sys_get_temp_dir() . '/kariricode-dotenv-lane-load-' . getmypid();
@mkdir($directory);
file_put_contents($directory . '/.env', implode("\n", $lines) . "\n");
$configuration = new DotenvConfiguration(loadMode: LoadMode::Overwrite);

$total = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    for ($load = 0; $load < LANE_LOADS; ++$load) {
        $dotenv = new Dotenv($directory, $configuration);
        $dotenv->load();

        foreach ($dotenv->variables() as $loaded) {
            $total += strlen($loaded->rawValue);
        }
    }
}

unlink($directory . '/.env');
rmdir($directory);

if ($total !== $passes * LANE_LOADS * $expected) {
    fwrite(STDERR, sprintf("The lane read %d characters where %d were expected.\n", $total, $passes * LANE_LOADS * $expected));
    exit(1);
}
