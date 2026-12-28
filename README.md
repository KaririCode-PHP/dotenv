# KaririCode Dotenv

[![CI](https://github.com/KaririCode-PHP/dotenv/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/dotenv/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/dotenv)](https://packagist.org/packages/kariricode/dotenv)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

Loads .env files with type casting, encrypted values, a validation DSL, an OPcache-friendly cache and a CLI.

`.env` loader with automatic type casting, per-value AES-256-GCM encryption, a validated OPcache-friendly cache, batch validation (fluent DSL and schema files), environment-aware cascade loading, variable processors, allow/deny filtering, introspection and a CLI.

## Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Type casting](#type-casting)
- [Load modes and cascade](#load-modes-and-cascade)
- [Variable interpolation](#variable-interpolation)
- [Validation](#validation)
- [Encryption](#encryption)
- [Production cache](#production-cache)
- [Processors and filtering](#processors-and-filtering)
- [CLI](#cli)
- [Limits](#limits)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Features

Automatic casting of `true`/`42`/`3.14`/`null`/JSON values; three load modes for pre-existing variables; cascade loading (`.env` → `.env.local` → `.env.{env}` → `.env.{env}.local`); `${VAR}`, `${VAR:-default}`, `${VAR:+alternate}` interpolation, also across files; validation that reports every failure at once; encrypted values decrypted transparently at load; a cache that never serves stale values and never stores plaintext secrets; a CLI whose `encrypt`/`decrypt` never change what the application loads.

## Requirements

- PHP ^8.4
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.11
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^2.0.3 || ^3.0

## Installation

```bash
composer require kariricode/dotenv
```

`ext-openssl` is needed only for encrypted values.

## Usage

Save this as `demo.php` beside `composer.json` and run `php demo.php`. The example creates its own temporary environment file and removes it afterward.

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use KaririCode\Dotenv\Dotenv;
use KaririCode\Dotenv\ValueObject\DotenvConfiguration;

$directory = sys_get_temp_dir() . '/dotenv-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    file_put_contents($directory . '/.env', "DEMO_PORT=5432\nDEMO_DEBUG=true\n");
    $dotenv = new Dotenv($directory, new DotenvConfiguration(populateEnv: false, populateServer: false));
    $dotenv->load();

    assert($dotenv->get('DEMO_PORT') === 5432);
    assert($dotenv->get('DEMO_DEBUG') === true);
    echo $dotenv->get('DEMO_PORT'), PHP_EOL;
} finally {
    unlink($directory . '/.env');
    rmdir($directory);
}
```

### Using application files

```php
// illustrative — reads files or directories of your application
use KaririCode\Dotenv\Dotenv;
use function KaririCode\Dotenv\env;

$dotenv = new Dotenv(__DIR__);
$dotenv->load();

env('APP_DEBUG');   // bool(true)   from APP_DEBUG=true
env('DB_PORT');     // int(5432)    from DB_PORT=5432
env('CACHE_TTL');   // null         from CACHE_TTL=null
```

Every library error implements `KaririCode\Dotenv\Exception\DotenvException`, so one `catch` covers them all. Each also belongs to one kariricode/contract exception family (Validation, NotFound, Configuration or Runtime) and carries a code from block 2700–2799 in `$errorCode`; its message starts with `[ENV_<code>]` and never contains a value, a key or a payload (ADR-010).

Components that read the environment through kariricode/contract can take the loaded values from `Integration\DotenvEnvironmentResolver`:

```php
// illustrative — $dotenv comes from your application or an earlier example
use KaririCode\Dotenv\Integration\DotenvEnvironmentResolver;

$environment = new DotenvEnvironmentResolver($dotenv); // Environment\EnvironmentResolver
$dsn = $environment->get('DATABASE_URL') ?? 'sqlite::memory:';
```

## Type casting

Detection order: Null (200) → Boolean (190) → Integer (180) → Float (170) → JSON object (160) → JSON array (150) → String. `yes`/`no`/`on`/`off` are booleans; the empty string stays a string. Custom detectors and casters plug in with `addTypeDetector()` / `addTypeCaster()`; `typeCasting: false` keeps everything as strings. See [SPEC-003](docs/spec/SPEC-003-type-system.md).

## Load modes and cascade

```php
use KaririCode\Dotenv\Dotenv;
use KaririCode\Dotenv\Enum\LoadMode;
use KaririCode\Dotenv\ValueObject\DotenvConfiguration;

$dotenv = new Dotenv(__DIR__, new DotenvConfiguration(loadMode: LoadMode::SkipExisting));
$dotenv->bootEnv();            // environment: argument, config, APP_ENV, else "dev"
$dotenv->environment();        // e.g. "production"
```

| Mode | Variable already in the process | Later file of the cascade |
|---|---|---|
| `Immutable` (default) | `ImmutableException` | overrides |
| `Overwrite` | file wins | overrides |
| `SkipExisting` | process wins (references see the process value too) | overrides |

`.env.test.local` is never loaded, so test runs are reproducible. See [ADR-006](docs/adr/ADR-006-load-modes.md) and [ADR-007](docs/adr/ADR-007-environment-cascade.md).

## Variable interpolation

```ini
APP_NAME=KaririCode
GREETING="Welcome to ${APP_NAME}"
CACHE_HOST=${REDIS_HOST:-localhost}
HAS_CACHE=${REDIS_HOST:+yes}
PRICE="costs \$5"          # \$ is a literal dollar sign
PASSWORD='pa$word'         # single quotes are literal
DSN="pgsql:pass=${PASSWORD}"
```

Expansion is a single pass: a substituted value is never expanded again, so `DSN` receives `pa$word` intact. References resolve against earlier lines, earlier files of the cascade, then the process environment. See [SPEC-002](docs/spec/SPEC-002-env-syntax.md).

## Validation

```php
// illustrative — $dotenv comes from your application or an earlier example
$dotenv->validate()
    ->required('DB_HOST', 'DB_PORT', 'APP_ENV')
    ->integer('DB_PORT')->between(1, 65535)
    ->allowedValues('APP_ENV', ['local', 'staging', 'production'])
    ->ifPresent('REDIS_HOST')->notEmpty()
    ->assert();                                  // one exception listing every failure

$dotenv->loadWithSchema(__DIR__ . '/.env.schema'); // same rules, declared in a file
```

Rules only run against variables that are present; `required()` adds the presence check. See [SPEC-005](docs/spec/SPEC-005-validation.md) and [SPEC-006](docs/spec/SPEC-006-schema-format.md).

## Encryption

```bash
vendor/bin/kariricode-dotenv keygen
vendor/bin/kariricode-dotenv encrypt .env --key=<64-hex-key>
```

```php
// illustrative — $key comes from your application or an earlier example
use KaririCode\Dotenv\Dotenv;
use KaririCode\Dotenv\ValueObject\DotenvConfiguration;

$dotenv = new Dotenv(__DIR__, new DotenvConfiguration(encryptionKey: $key));
$dotenv->load();   // or set DOTENV_PRIVATE_KEY in the process environment
```

Values become `encrypted:<base64(nonce ‖ ciphertext ‖ tag)>`. Other values can reference encrypted ones and receive the plaintext. See [SPEC-004](docs/spec/SPEC-004-encryption.md) and [ADR-004](docs/adr/ADR-004-encryption-format.md).

## Production cache

```php
use KaririCode\Dotenv\Dotenv;
use KaririCode\Dotenv\ValueObject\DotenvConfiguration;

// Deploy step, same environment and boot method as the application:
$dotenv = new Dotenv(__DIR__);
$dotenv->bootEnv();
$dotenv->dumpCache(__DIR__ . '/.env.cache.php');   // or: vendor/bin/kariricode-dotenv cache:dump

// Application:
$dotenv = new Dotenv(__DIR__, new DotenvConfiguration(cachePath: __DIR__ . '/.env.cache.php'));
$dotenv->bootEnv();   // no parsing when the cache matches
```

The cache is used only when it was produced by the same loader for the same requested environment and every file of the cascade is unchanged; otherwise the files are parsed. With a key configured, every cached value is stored encrypted. See [ADR-005](docs/adr/ADR-005-opcache-cache.md).

## Processors and filtering

```php
// illustrative — $dotenv comes from your application or an earlier example
use KaririCode\Dotenv\Core\Processor\{CsvToArrayProcessor, UrlNormalizerProcessor};
use KaririCode\Dotenv\ValueObject\DotenvConfiguration;

$dotenv->addProcessor('ALLOWED_IPS', new CsvToArrayProcessor());   // "a, b" → ["a", "b"]
$dotenv->addProcessor('*_URL', new UrlNormalizerProcessor());      // glob patterns

new DotenvConfiguration(allowList: ['DB_*', 'APP_*'], denyList: ['*_SECRET']);
```

Built-in processors: `CsvToArrayProcessor`, `Base64DecodeProcessor`, `TrimProcessor`, `UrlNormalizerProcessor`. See [SPEC-007](docs/spec/SPEC-007-processors.md).

## CLI

```
vendor/bin/kariricode-dotenv debug | validate | encrypt | decrypt | cache:dump | cache:clear | diff | example:generate | keygen
```

`debug` masks encrypted values unless `--reveal`; `example:generate` never copies secret material; `encrypt` skips values with references. See [SPEC-008](docs/spec/SPEC-008-cli.md).

## Limits

- A variable blocked by `denyList` is not loaded, but a reference to it from an allowed variable still receives the file's value ([code review](docs/CODE-REVIEW.md)).
- The production cache checks freshness by file metadata: an in-place edit that keeps the size, the second and the inode is not detected ([ADR-005](docs/adr/ADR-005-opcache-cache.md)).
- With OPcache's `validate_timestamps=0`, PHP-FPM must be reloaded after `cache:dump` ([ADR-005](docs/adr/ADR-005-opcache-cache.md)).
- Type detection gives a value one type by priority: there are no composite types, and `"true"` is always a boolean ([ADR-003](docs/adr/ADR-003-type-system.md)).
- Tested on Linux with the PHP CLI only; Windows, macOS and PHP-FPM are not exercised ([code review](docs/CODE-REVIEW.md)).

## Conformance

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). The quality record of the prior released revision is [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md); the records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | ENV 2700–2799 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 53 public types tagged `@api` are covered: within 5.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.8.1 §32.3). A member to be removed is deprecated first, in a minor release, with its replacement named in its `@deprecated` tag, and goes in the next major. The 7 types tagged `@internal` are implementation: other packages do not use them, and they may change in any release. Message texts, performance and cache or serialized formats are not part of the promise.

## Development

The current engineering target is Specification 4.10.3; the declared 4.8.1 conformance is unchanged and the new target does not establish admission. Its quality gates run through the signed and admitted 1.14.2 release of [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`), which installs the toolchain pinned in `devkit.php` into `.kcode/` (ADR-009); [CONTRIBUTING.md](CONTRIBUTING.md) has the setup.

```bash
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan
composer perf-cachegrind  # the instructions of the resolver lane, where Valgrind is installed (ADR-012)
```

## Documentation

- [SPEC-001: KaririCode\Dotenv Component](docs/spec/SPEC-001-dotenv-component.md)
- [SPEC-002: .env File Syntax](docs/spec/SPEC-002-env-syntax.md)
- [SPEC-003: Type System](docs/spec/SPEC-003-type-system.md)
- [SPEC-004: Encryption](docs/spec/SPEC-004-encryption.md)
- [SPEC-005: Validation](docs/spec/SPEC-005-validation.md)
- [SPEC-006: Schema Format (.env.schema)](docs/spec/SPEC-006-schema-format.md)
- [SPEC-007: Variable Processors](docs/spec/SPEC-007-processors.md)
- [SPEC-008: CLI Tooling](docs/spec/SPEC-008-cli.md)
- [Architecture decision records](docs/adr) (12)
- [QD-V480-COMPLIANCE: kariricode/dotenv](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/dotenv](docs/quality/QD-V460-COMPLIANCE.md)
- [QD-V433-COMPLIANCE: kariricode/dotenv 4.5.0](docs/quality/QD-V433-COMPLIANCE.md)
- [Code Review Record — KaririCode\Dotenv 4.5.0](docs/CODE-REVIEW.md)

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/dotenv/issues); pull requests
must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
