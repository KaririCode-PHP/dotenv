# KaririCode Dotenv

[![CI](https://github.com/KaririCode-PHP/dotenv/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/dotenv/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/dotenv)](https://packagist.org/packages/kariricode/dotenv)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.1)

Loads .env files with type casting, encrypted values, a validation DSL, an OPcache-friendly cache and a CLI.

Configuration that lives in the environment arrives as text, from several files,
and a missing value is often found only when a request needs it. This library
reads the `.env` files of a project, turns each value into the PHP type it means,
checks them all at once at start-up and can keep the secret ones encrypted in the
file. Use it to boot a web application, a worker or a command-line tool with
different settings per environment, to stop a deploy whose configuration is
incomplete, to commit a `.env` whose secrets only the server can read, or to
compare and document environment files from a shell.

It works in any PHP 8.4 project, without a framework and without a running
service. Encryption needs `ext-openssl`; the rest needs no extra extension.

## Contents

- [Overview](#overview)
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
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

A `Dotenv` object reads the files of one directory, resolves the references
between variables, decrypts, casts and stores each value, and copies the text to
`$_ENV` and `$_SERVER` unless you turn that off. You then read a value with
`$dotenv->get()` or the `env()` function. What happens when the process already
defines a variable is a choice you make, and the default is to stop.

| You want to | Use | See |
|---|---|---|
| read `DB_PORT` as an integer and `APP_DEBUG` as a boolean | `load()` and `get()` | [Usage](#usage) |
| keep defaults, local overrides and one file per environment | `bootEnv()` | [Load modes and cascade](#load-modes-and-cascade) |
| let the variables of the server or container win over the file | `LoadMode::SkipExisting` | [Load modes and cascade](#load-modes-and-cascade) |
| stop at start-up with a list of everything that is missing or wrong | `validate()` or a `.env.schema` file | [Validation](#validation) |
| commit a `.env` file without its secrets in plain text | `encrypt` on the command line and `DOTENV_PRIVATE_KEY` on the server | [Encryption](#encryption) |
| skip parsing on each request in production | `cache:dump` in the deploy and `cachePath` in the application | [Production cache](#production-cache) |
| turn `10.0.0.1, 10.0.0.2` into a list | a processor | [Processors and filtering](#processors-and-filtering) |
| find out which file set a variable, or how two files differ | `debug` and `diff` on the command line | [CLI](#cli) |

**Boundaries.** The library reads local files and the process environment; it
does not fetch secrets from a remote vault. The application keeps the encryption
key out of the repository, protects the files and the cache with permissions, and
decides what to do when validation fails. For configuration in YAML, TOML, INI,
JSON or PHP files, use
[`kariricode/configurator`](https://github.com/KaririCode-PHP/configurator).

## Features

- **Loading.** One file or several by name, required (`load()`) or optional
  (`safeLoad()`), or the cascade `.env`, `.env.local`, `.env.{env}`,
  `.env.{env}.local` (`bootEnv()`).
  [Load modes and cascade](#load-modes-and-cascade)
- **Variables the process already has.** Three modes: stop with an exception (the
  default), let the file win, or let the process win.
  [Load modes and cascade](#load-modes-and-cascade)
- **Types.** Booleans, integers, floats, `null`, JSON objects and arrays are
  recognized from the text. Casting can be turned off, and your own detectors and
  casters added. [Type casting](#type-casting)
- **References.** `${VAR}`, `${VAR:-default}` and `${VAR:+alternate}`, within a
  file, between files and to the process environment.
  [Variable interpolation](#variable-interpolation)
- **Validation.** Presence, not empty, integer, boolean, numeric, range, allowed
  values, regular expression, URL, e-mail and your own rules, as chained calls or
  in a schema file. Every failure is reported in one exception.
  [Validation](#validation)
- **Encrypted values.** AES-256-GCM for each value, decrypted while loading. The
  file keeps its names, comments and layout. [Encryption](#encryption)
- **Cache.** A PHP file that OPcache can keep in memory. It is ignored when a
  source file changed, and its values are encrypted when a key is set.
  [Production cache](#production-cache)
- **Processors.** Split a list, decode base64, trim, end a URL with one slash, or
  run your own transformation, on one variable or on a name pattern.
  [Processors and filtering](#processors-and-filtering)
- **Allow and deny lists.** Name patterns decide which variables of a file are
  loaded. [Processors and filtering](#processors-and-filtering)
- **Inspection.** `variables()` and `debug()` give the source file, the type and
  whether a value was overridden or encrypted. A value read from the production
  cache has `cache` as its source.
  [SPEC-001](docs/spec/SPEC-001-dotenv-component.md)
- **Command line.** Nine commands to inspect, validate, encrypt, decrypt, cache,
  compare and document environment files. [CLI](#cli)
- **Integration through a contract.** `DotenvEnvironmentResolver` gives the loaded
  values to any component that takes the `EnvironmentResolver` interface of
  `kariricode/contract`. [Usage](#read-the-values-through-a-contract)
- **Parts for your own tools.** The parser, the scanner that preserves comments
  and layout, the file cipher, the schema parser and the cache work without
  loading anything into the process.
  [SPEC-001](docs/spec/SPEC-001-dotenv-component.md)

## Requirements

- PHP ^8.4
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.11
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^3.0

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

`env()` reads `$_ENV`, `$_SERVER` and `getenv()` and applies the built-in types; names that start with `HTTP_` have a rule of their own ([Limits](#limits)). `$dotenv->get()` reads what this instance loaded, with your own detectors, casters and processors applied.

### Read the values through a contract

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

A request header is not a variable of the process, although PHP puts it in `$_SERVER` ([Limits](#limits)).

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

Values become `encrypted:v2:<base64(nonce ‖ ciphertext ‖ tag)>`, bound to the name of their variable. Other values can reference encrypted ones and receive the plaintext. See [SPEC-004](docs/spec/SPEC-004-encryption.md) and [ADR-004](docs/adr/ADR-004-encryption-format.md).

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

The cache is used only when it was produced by the same loader for the same requested environment, with the same name filters and key, and every file of the cascade is unchanged. Otherwise, and when the cache file is damaged, the files are parsed: the source of a value in `variables()` is `cache` only when the cache was used. With a key configured, every cached value is stored encrypted. See [ADR-005](docs/adr/ADR-005-opcache-cache.md).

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

```text
vendor/bin/kariricode-dotenv debug | validate | encrypt | decrypt | cache:dump | cache:clear | diff | example:generate | keygen
```

| Command | What it does |
|---|---|
| `debug` | lists each variable with its type, source file and value; values stored encrypted, and those that refer to one, are masked unless `--reveal` |
| `validate` | checks the environment against `--schema=<file>`, or that every name in `.env.example` is defined |
| `encrypt`, `decrypt` | rewrite the values of a file in place or to `--output`; `encrypt` skips values with references, and only the owner may read the file that `decrypt` writes |
| `cache:dump`, `cache:clear` | write or remove the production cache |
| `diff` | compares the parsed values of two files |
| `example:generate` | writes `.env.example` with the names and comments, never the values |
| `keygen` | prints a new encryption key |

`--dir`, `--env` and `--mode` choose the project, the environment and the load mode for `debug`, `validate` and `cache:dump`. See [SPEC-008](docs/spec/SPEC-008-cli.md).

## Limits

- An encrypted value loaded without a key stays the literal text `encrypted:…`, and no error is raised ([SPEC-004](docs/spec/SPEC-004-encryption.md)).
- Decrypted values are copied to `$_ENV` and `$_SERVER` by default, where a dump of either shows them; set `populateEnv` and `populateServer` to `false` and read with `get()` to avoid it.
- PHP gives the headers of a request names that start with `HTTP_`, so such a name is a variable only when a file, the process itself or `$_ENV` has it, and never because `$_SERVER` does. Avoid these names all the same: the value of a file takes the place of the header in `$_SERVER`; `env()` misses it when the header holds the same text and `variables_order` has an `E`, which `get()` does not; and under plain CGI the headers are the process environment. The other names of a request, such as `CONTENT_TYPE`, `REMOTE_USER` and `SERVER_NAME`, count as variables of the process: do not use them ([ADR-006](docs/adr/ADR-006-load-modes.md)).
- Only the owner may read the file that `decrypt` writes: when another user runs the application, give that user the right ([SPEC-008](docs/spec/SPEC-008-cli.md)).
- The `debug` command masks encrypted values and the values that refer to them; a secret stored as plain text is printed ([SPEC-008](docs/spec/SPEC-008-cli.md)).
- A value that a release before 5.3 encrypted is not bound to the name of its variable: two of them swapped in a file are both accepted. Run `decrypt` and `encrypt` to write them in the present format, which an older release cannot read. To rename a variable, decrypt the file first ([SPEC-004](docs/spec/SPEC-004-encryption.md)).
- The `encrypt` command skips a value that contains a `${VAR}` reference, so a secret written next to one stays in plain text; the command lists what it skipped ([SPEC-004](docs/spec/SPEC-004-encryption.md)).
- Without a key, the production cache holds the values as plain text. Only who may read every file that it was built from may read it; when another user runs the application, give that user the right, or dump the cache as that user: the application parses the files when it cannot read the cache ([ADR-005](docs/adr/ADR-005-opcache-cache.md)).
- In a schema file, a range is checked only when both `min` and `max` are present, and `default` is documentation: it sets no value. Rules before the first header are ignored ([SPEC-006](docs/spec/SPEC-006-schema-format.md)).
- A variable blocked by `denyList` is not loaded, but a reference to it from an allowed variable still receives the file's value ([code review](docs/CODE-REVIEW.md)).
- The production cache checks freshness by file metadata: an in-place edit that keeps the size, the second and the inode is not detected ([ADR-005](docs/adr/ADR-005-opcache-cache.md)).
- With OPcache's `validate_timestamps=0`, PHP-FPM must be reloaded after `cache:dump` ([ADR-005](docs/adr/ADR-005-opcache-cache.md)).
- Type detection gives a value one type by priority: there are no composite types, and `"true"` is always a boolean ([ADR-003](docs/adr/ADR-003-type-system.md)).
- An integer loses its leading zeros, and one beyond the range of PHP stays a string; use `typeCasting: false`, or read `rawValue`, for codes and numeric passwords ([SPEC-003](docs/spec/SPEC-003-type-system.md)).
- Tested on Linux with the PHP CLI only; Windows, macOS and PHP-FPM are not exercised ([code review](docs/CODE-REVIEW.md)).

## Errors

Every library error implements `KaririCode\Dotenv\Exception\DotenvException`, so one `catch` covers them all. Each also belongs to one kariricode/contract exception family and carries an `EnvCode` case in `$errorCode`; its message starts with `[ENV_<code>]` and never contains the value of a variable, a key or a payload ([ADR-010](docs/adr/ADR-010-exceptions-on-the-family-bases.md)).

| Exception (family) | Codes | Raised when |
|---|---|---|
| `ParseException` (Validation) | 2700, 2701 | a variable name is invalid or a quote is not closed |
| `FileNotFoundException` (NotFound) | 2710 | a required file or schema is missing or unreadable |
| `ImmutableException` (Runtime) | 2711 | the process already defines a variable and the mode is `Immutable` |
| `ConfigurationException` (Configuration) | 2720–2725 | an environment name, separator, option, pattern or key is invalid |
| `ValidationException` (Validation) | 2730–2732 | variables are missing, rules fail or a schema type is unknown; `errors()` lists every failure |
| `ConversionException` (Validation) | 2740, 2741 | a value is not valid base64, or not the JSON structure expected |
| `EncryptionException` (Runtime) | 2750–2752 | a value cannot be encrypted, or a payload is malformed, altered or read with the wrong key |
| `CacheException` (Runtime) | 2760, 2761 | the cache file cannot be written, or nothing was loaded before the dump |

## Conformance

This revision declares KaririCode Specification 4.11.1, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4111-COMPLIANCE](docs/quality/QD-V4111-COMPLIANCE.md).

The records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | ENV 2700–2799 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 53 public types tagged `@api` are covered: within 5.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.11.1 §32.3). A member to be removed is deprecated first, in a minor release, with its replacement named in its `@deprecated` tag, and goes in the next major. The 9 types tagged `@internal` are implementation: other packages do not use them, and they may change in any release. Message texts, performance and cache or serialized formats are not part of the promise.

5.3.0 makes an exception, for security: a name that starts with `HTTP_` no longer comes from `$_SERVER`, where PHP puts the headers of a request. `env()`, references and validation find such a variable only in a file, in the process itself or in `$_ENV` ([Limits](#limits), [ADR-006](docs/adr/ADR-006-load-modes.md)). It did not wait for 6.0, because a client could choose the value.

## Development

The tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`). Install once the release that [ci.yml](.github/workflows/ci.yml) pins by version and SHA-256, then run the commands below ([ADR-009](docs/adr/ADR-009-toolchain-through-kcode.md)); [CONTRIBUTING.md](CONTRIBUTING.md) has the setup.

```bash
composer install     # the runtime dependencies
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan, fail-closed tests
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
