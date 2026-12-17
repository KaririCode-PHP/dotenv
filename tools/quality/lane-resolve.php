<?php

declare(strict_types=1);

/*
 * The workload of the lane dotenv-resolve, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): components read the environment
 * through kariricode/contract's EnvironmentResolver, which this package
 * implements over the variables it loaded, and a component may read it on
 * the requests it serves; loading the files is not on that path, since it
 * runs once at boot. Devkit passes the number of passes in $argv[1] and
 * counts the instructions of one steady pass. A pass makes 1,000 reads
 * through DotenvEnvironmentResolver, a fifth of them of a name that is not
 * defined; it reads every value (E-094), and a run whose total differs from
 * the expected one fails (ADR-012).
 */

use KaririCode\Dotenv\Dotenv;
use KaririCode\Dotenv\Integration\DotenvEnvironmentResolver;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// resolver, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_READS = 1_000;

$passes = (int) ($argv[1] ?? 1);

$directory = sys_get_temp_dir() . '/kariricode-dotenv-lane-' . getmypid();
@mkdir($directory);
file_put_contents($directory . '/.env', "APP_ENV=production\nDB_HOST=db.internal\nDB_PORT=5432\nCACHE_TTL=300\n");
$dotenv = new Dotenv($directory);
$dotenv->load();
unlink($directory . '/.env');
rmdir($directory);

$resolver = new DotenvEnvironmentResolver($dotenv);
$names = ['APP_ENV', 'DB_HOST', 'DB_PORT', 'CACHE_TTL', 'NOT_DEFINED'];

$total = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    for ($read = 0; $read < LANE_READS; ++$read) {
        $total += strlen($resolver->get($names[$read % 5]) ?? '');
    }
}

$perPass = (LANE_READS / 5) * (strlen('production') + strlen('db.internal') + strlen('5432') + strlen('300'));
if ($total !== $passes * $perPass) {
    fwrite(STDERR, sprintf("The lane read %d characters where %d were expected.\n", $total, $passes * $perPass));
    exit(1);
}
