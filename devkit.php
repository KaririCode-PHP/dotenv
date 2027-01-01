<?php

declare(strict_types=1);

// KaririCode Devkit (kcode) installs the toolchain into .kcode/ and runs it
// with the configs committed at the root (ADR-009). Versions are exact,
// so every run uses the toolchain the gates were last verified with (§32).
return [
    // Components read the environment through the EnvironmentResolver this
    // package implements, and may do so on the requests they serve: the lane
    // counts the instructions of a read, and `composer perf-cachegrind` fails
    // when it grows more than 1% (§13.4, E-078; ADR-012). Under PHP-FPM the
    // files are loaded at each request without the production cache: a second
    // lane counts that.
    'performance' => [
        'benchmarks' => [
            'dotenv-resolve' => ['script' => 'tools/quality/lane-resolve.php'],
            'dotenv-load' => ['script' => 'tools/quality/lane-load.php'],
        ],
        'modes' => ['opcache', 'jit'],
        'tolerance' => 0.01,
        'instruction_baseline' => 'tools/quality/devkit-instructions.json',
    ],
    'quality_profile' => 'kariricode',
    'root_configs' => true,
    'tools' => [
        'phpunit' => '11.5.56',
        'phpstan' => '2.3.7',
        'phpstan/phpstan-strict-rules' => '2.1.2',
        'phpstan/phpstan-phpunit' => '2.1.4',
        'psalm' => '6.19.1',
        'php-cs-fixer' => '3.95.27',
        'infection/infection' => '0.35.5',
    ],
];
