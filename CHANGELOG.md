# Changelog

All notable changes to `kariricode/dotenv`. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [5.3.0] — 2027-01-02

### Added

- `Encryptor::keyId()` gives the identifier of the key in use, the one that `keygen` prints. It does not tell the key.

### Changed

- A schema file with a line that starts with `[` and is no header, such as `[DB_PORT`, is refused with ENV_2732 and the
  number of the line. Its rules were ignored without an error.

### Fixed

- The production cache records `allowList`, `denyList` and `strictNames`, and is not used with others: written with a
  narrower configuration, it lacked variables without an error. Dump the cache again after the update; until then the
  files are parsed.
- A UTF-8 byte order mark at the start of a schema file no longer hides its first section.
- A production cache that was written with another key is ignored, and the files are parsed, as for any other cache that
  does not match. After a change of the key, every load failed with ENV_2752 until somebody deleted the cache. A cache
  file that was cut short, for example by an interrupted copy, is ignored too; it stopped the load with a PHP
  `ParseError`. In `variables()` and `debug()` the source of a value is `cache` only when the cache was used: if it
  names a file, dump the cache again. With the right key, a value that does not open still stops the load.

### Security

- `encrypt` binds each value to the name of its variable (`encrypted:v2:`), so two encrypted values that somebody
  swapped in a file are refused. Values of earlier releases are read as before; run `decrypt` and `encrypt` to bind
  them. **A release before 5.3 cannot read the new form**: update every application that reads a file before you encrypt
  it with this release. `Encryptor::encrypt()` and `decrypt()` take the name as an optional argument.
- The production cache is readable only by who may read every file that it was built from; it was created with the
  default permissions of the process. **If the user who deploys is not the one who runs the application**, the
  application may no longer read the cache, and parses the files at each request: dump the cache as the user of the
  application, or give that user the right to read the files.
- A request header can no longer set a variable. PHP stores the header `Proxy` in `$_SERVER` as `HTTP_PROXY`, so under
  `SkipExisting` a client could replace the `HTTP_PROXY` of the file, and in every mode `${HTTP_PROXY}`, `required()`,
  `validate()` and `env()` accepted the header; under `Immutable` it stopped the load. A name that starts with `HTTP_`
  now comes from the files, from the process itself or from `$_ENV`. **If your code writes such a variable only in
  `$_SERVER`**, write it in `$_ENV`; with `populateEnv: false`, read it with `get()`. The value of the file takes the
  place of the header in `$_SERVER` in every mode, as it did under `Overwrite`: rename a variable that has the name of a
  header your application reads, such as `HTTP_HOST`.
- `decrypt` leaves a file that only its owner may read. It created the file for everyone to read, or kept the mode of
  the one that was there, so other users of the machine could read the secrets. **If another user runs the
  application**, give that user the right to read the file after you decrypt it. Files that an earlier release decrypted
  keep their mode: restrict them yourself (`chmod 600`).
- `debug` masks a value that the process supplies when a file ever stores that name encrypted, not only in its last
  definition.
- A tool that dumps the objects in the arguments of a stack trace no longer finds the lines of the file in them.

### Tests

- A second instruction lane, `dotenv-load`, counts a load that parses a file of 200 variables.

## [5.2.1] — 2026-12-30

### Changed

- The package declares KaririCode Specification 4.11.1. Its erratum concerns `kariricode/contract`
  only, so no rule changes here.

### Fixed

- `Encryptor::encrypt()` could return values that `decrypt()` refuses (ENV_2752), and `dumpCache()`
  with a key could stop with an "Out of memory" error, when PHP runs with the tracing JIT and is
  older than 8.4.29 or 8.5.14. PHP lost the authentication tag once it had compiled the method
  (php-src GH-25359). The JIT is off by default; `opcache.jit` set to `tracing`, `on` or a number
  such as `1255` turns the tracing JIT on. Releases 4.5.0 to 5.2.0 are affected. A small number of
  texts does not mean that you are safe: when measured, it began after 27 to 127 texts in one
  process, and then in every process that shares the OPcache, as the workers of a PHP-FPM pool do.
  If values were encrypted with such a PHP, open each of them once. Delete every value that does
  not open, and encrypt its text again.

## [5.2.0] — 2026-12-28

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
  An application that still needs 2.x stays on 5.1.2, the last release that accepts it; with a range such as
  `^5.0`, Composer chooses that release.

## [5.1.2] — 2026-12-28

### Security

- The CLI's `debug` masks a value that refers to an encrypted one, directly or
  through other variables, and also when the process supplies the value of that
  name. It printed the secret inside such a value.
- A printed stack trace no longer shows the values, file contents and keys the library's
  methods receive (`#[\SensitiveParameter]`). It did when PHP's
  `zend.exception_ignore_args` was off, its default without a `php.ini`.

### Fixed

- A schema header such as `[DB.PORT]`, `[ DB_PORT ]` or `[DB_PORT] # note` starts
  its own section. Its rules went to the section above and replaced the real
  ones, so a wrong value could pass. Rules that were never applied now are.
- `NAME= # text` is an empty value with a comment, as SPEC-002 §7 says. It loaded
  `# text`, so a secret left empty passed `required` and `notEmpty`. Where the
  `#` belongs to the value, write `COLOR=#fff` or quote it.
- `encrypt` and `decrypt` refuse `--key` without a value, for example from an
  empty shell variable; `encrypt` made a new key and used it.
- `encrypt` uses `DOTENV_PRIVATE_KEY` when `--key` is not given, and refuses a key
  that cannot read the values already encrypted. It could leave a file with the
  values of two keys, which no longer loads. A script that relied on a new key
  while the variable is set must now make one with `keygen` and pass it in `--key`.
- An integer beyond the range of PHP stays a string. `get()` returned the largest
  or smallest `int` in its place, without an error.
- A load that throws publishes nothing: `$_ENV`, `$_SERVER`, `putenv()` and
  `get()` keep what they held. The variables before the failure stayed set.
  Variables are now published together at the end of the load, so a processor
  no longer finds earlier ones in `$_ENV` while the load runs.

### Changed

- `kariricode/exception` 3.x is accepted beside 2.x (`^2.0.3 || ^3.0`).
- Development only: DevKit 1.15.0 with its own cognitive complexity rule (E-099)
  replaces the abandoned package; CI checks the tag and the origin of the tool.
- The tests of the security controls form the `fail-closed` group, which
  `composer security` runs.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Documentation

- The README and `SECURITY.md` name limits found in review: names are not
  authenticated, and the cache keeps neither the permissions of `.env` nor the
  allow and deny lists.
- `IsBooleanRule` states that `1` and `0` pass the rule and load as integers;
  the Quick Start of `Dotenv` imports `env()`.
- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101).

## [5.1.1] — 2026-12-20

### Documentation

- Route private vulnerability reports to security@kariricode.org and clarify the
  support boundaries in `SECURITY.md`. No runtime changes.

## [5.1.0] — 2026-12-17

Conformance with KaririCode Specification 4.8.1 (ADR-012). Nothing a 5.0
caller uses is removed.

### Added

- `EncryptionException::encryptionRefused()`,
  `ValidationException::unknownSchemaType()`,
  `ConfigurationException::environmentNameInvalid()`,
  `optionValueNotAllowed()` and `invalidRegex()`, and
  `ParseException::variableNameInvalid()`: one rule each, no text taken from
  the caller and no rejected value in the message.
- Typed failure data: `CacheException::$path`;
  `ConfigurationException::$option`, `$allowed` and `$pattern`;
  `ConversionException::$expected`; `EncryptionException::$opensslError`;
  `FileNotFoundException::$path`; `ImmutableException::$variable`;
  `ParseException::$lineNumber` and `$filePath`.
- `EnvironmentValidator::integer()`, `boolean()` and `numeric()`.
- Instruction lane `dotenv-resolve`, with its baseline in
  `tools/quality/devkit-instructions.json` and `composer perf-cachegrind`
  (§13.4).
- `ExceptionShapeTest` and `TestNamesTest` in the conformance suite.

### Changed

- The parser, the schema, the regular-expression rule, the environment
  name and the encryptor raise the new named constructors: no message
  repeats a rejected name, type, pattern or value, nor OpenSSL's error
  (E-047). Messages are not part of the compatibility promise (§32.3).
- Two inline `@var` tags of `DotenvParser` that changed nothing go; the
  three of `Dotenv` name the Psalm limitation they work around (E-077).
- Tests carry `#[Test]` and no `test` prefix (§19.8); the PER-CS rule set
  takes its canonical name, `@PER-CS3x0`.
- CI runs KaririCode Devkit 1.9.0 from its release PHAR, checked by SHA-256;
  `composer.json` declares Specification 4.8.1.

### Deprecated

- `EncryptionException::encryptionFailed()`,
  `ValidationException::schemaViolation()`,
  `ConfigurationException::invalidEnvironmentName()`, `invalidOption()` and
  `invalidRegexPattern()`, and `ParseException::invalidVariableName()`: use
  the named constructor that replaces each. All go in 6.0.0.
- `EnvironmentValidator::isInteger()`, `isBoolean()` and `isNumeric()`,
  whose names ask a question (§18, E-089): use `integer()`, `boolean()` and
  `numeric()`. 6.0.0 removes them.
- The public constructors of `CacheException`, `ConfigurationException`,
  `ConversionException`, `EncryptionException`, `FileNotFoundException`,
  `ImmutableException` and `ParseException`, inherited from their
  `kariricode/exception` base: each class now declares it with
  `@deprecated 5.1.0 Private in 6.0.0`.

## [5.0.0] — 2026-12-16

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\Dotenv\Cache\` | `KaririCode\Dotenv\Core\Cache\` |
  | `KaririCode\Dotenv\Processor\` | `KaririCode\Dotenv\Core\Processor\` |
  | `KaririCode\Dotenv\Schema\` | `KaririCode\Dotenv\Core\Schema\` |
  | `KaririCode\Dotenv\Security\` | `KaririCode\Dotenv\Core\Security\` |
  | `KaririCode\Dotenv\Type\` | `KaririCode\Dotenv\Core\Type\` |
  | `KaririCode\Dotenv\Validation\` | `KaririCode\Dotenv\Core\Validation\` |

- The tests mirror the new folders.
- The lock moves to kariricode/contract 2.16.0 and kariricode/exception
  2.1.10.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [4.5.1] — 2026-12-16

Declares KaririCode Specification 4.6.0. Nothing in the public API is
added, removed or renamed.

### Changed

- `composer.json` declares KaririCode Specification 4.6.0
  (`extra.kariricode.spec`), and `docs/quality/QD-V460-COMPLIANCE.md`
  records the gates it asks for.
- Every public type carries one tier of Specification §32.3 (`@api` or
  `@internal`); the README gains the Compatibility and Limits sections.
- The PHP examples of the README run in CI (`kcode docs:examples:run`).
- CI runs KaririCode Devkit 1.8.0 with the Specification 4.6 gates
  (`spec:check`, `perf:audit`), installs kcode with a verified checksum
  and pins every action by commit SHA.
- The README follows the KaririCode layout, with one license line.

## [4.5.0] — 2026-11-28

The first 4.x release on Packagist, which until now carried 1.x and 2.0.0:
the 4.x line was developed outside this repository and replaces 2.0.0 here.
It was prepared in two passes — the review of 2026-09-29, whose lists start
at "Security" below, and the conformance pass of 2026-11-28 to KaririCode
Specification V4.3.3, summarised first. Coming from 2.0.0, read both.

### Spec V4.3.3 conformance (2026-11-28)

**Breaking**

- Every exception carries an `EnvCode` from block 2700–2799, prefix `ENV`;
  messages start with `[ENV_<code>]`, quote paths and names, and never
  contain values, keys or payloads (ADR-010).
- `DotenvException` is the marker interface every exception implements,
  with `$errorCode`; `catch (DotenvException $e)` works as before, but code
  that extended the abstract class must implement the interface. Each
  concrete exception extends one kariricode/exception family base:
  Validation (`ParseException`, `ConversionException`,
  `ValidationException`), NotFound (`FileNotFoundException`),
  Configuration (`ConfigurationException`) and Runtime
  (`ImmutableException`, `EncryptionException`, `CacheException`).
- A key of the wrong size is `ConfigurationException::invalidEncryptionKey()`
  or `invalidPrivateKey()` (ENV_2724, ENV_2725), no longer an
  `EncryptionException`.
- `ValidationException::batchErrors()` joins its messages on one line;
  `errors()` still lists them one by one.
- The CLI prints exceptions with their code: `✗ [ENV_2752] Decryption
  failed — wrong key or corrupted payload.`
- Requires `kariricode/contract` ^2.11 and `kariricode/exception` ^2.0.3 || ^3.0
  (ADR-001 amended); `composer.lock` is committed; the tools left
  `require-dev`; `extra.kariricode` declares ARFA 1.3, ASVS 5.0 level 2,
  Spec 4.3.3 and the error-code range.

**Added**

- `Integration\DotenvEnvironmentResolver` implements kariricode/contract's
  `Environment\EnvironmentResolver` over a loaded instance (ADR-011).
- `Exception\EnvCode`; `tests/Conformance` with the ARFA 1.3 and Spec
  checks and the registry check; `SECURITY.md`; `CONTRIBUTING.md`;
  `docs/quality/QD-V433-COMPLIANCE.md`; ADR-009 to ADR-011.

**Changed**

- The quality gates run through KaririCode Devkit with the root configs:
  `composer check` (PER-CS 3.0, PHPStan max with the strict, PHPUnit and
  cognitive rules on `src`, the CLI and `tests`, Psalm level 1, the
  complexity budgets of §13, the three suites, mutation testing with
  MSI ≥ 80), `composer security` and `composer sbom`; CI runs them on
  PHP 8.4 and the suites on PHP 8.5 with the lowest dependencies, with
  actions pinned by commit SHA (ADR-009). The release workflow is gone.
- Every class has a docblock with the comment criteria of §17, every call
  with three or more arguments names them (§30), and ADR-001 to ADR-008
  follow the canonical layout.
- `env()` builds a `TypeSystem` per call instead of keeping one in a
  function-level static.
- `DotenvParser`, `EnvFileScanner`, `SchemaParser`, `PhpFileCache` and
  `Dotenv` split their longest methods to meet §13, without changing
  behaviour.

**Fixed**

- Patterns anchor their end with `\z` instead of `$`.
- `MatchesRegexRule` rejects an empty pattern before compiling it.
- A cache that cannot be written raises `CacheException` without a PHP
  warning first.

### Review of 2026-09-29

First release verified by executing the toolchain (PHPUnit, PHPStan level 9, PHP-CS-Fixer) on PHP 8.4. Earlier 4.x notes relied on reading the code only; see `docs/CODE-REVIEW.md`.

### Security

- **Cache no longer stores decrypted secrets.** With a key configured, `dumpCache()` stores every value encrypted — including plaintext derived from secrets such as `DATABASE_URL="…${DB_PASSWORD}…"`.
- **`example:generate` no longer leaks multiline values.** The body of a PEM key was copied into `.env.example`; multiline values are now dropped entirely.
- **`debug` masks encrypted values** as `[encrypted]` unless `--reveal` is given.

### Fixed

- **Parser:** `\$` inside double quotes is now a literal dollar sign; it was expanded anyway.
- **Parser:** expansion is single-pass. A value containing `$` referenced via `${NAME}` was expanded a second time (`pa$word` became `pa`); operands of `${A:-…}` are now literal as documented.
- **SkipExisting:** later files of the cascade override earlier ones again (`.env.local` could not override `.env`), and `${NAME}` references use the effective process value instead of the skipped file value (ADR-006).
- **Cross-file references** work with `populateEnv` and `populateServer` disabled.
- **References to encrypted values** in the same file receive the plaintext.
- **Cache staleness:** the cache now tracks every file of the `bootEnv()` cascade (present or absent); editing `.env.production` or creating `.env.local` invalidates it. A cache built by `load()` is never used by `bootEnv()`, and one built for another requested environment is ignored.
- **CLI `encrypt`:** values are taken exactly as the parser reads them, so the application loads identical values before and after (escapes and inline comments used to be encrypted literally); multiline values are handled; values with references are skipped and reported; `--output` is implemented.
- **CLI `decrypt`:** values are re-quoted so they read back byte-for-byte (a `$` was re-interpolated); a wrong key reports an error and exits 1 instead of a fatal error; `--output` is implemented.
- **CLI `cache:dump`** loads with `bootEnv()` (it used `safeLoad()`, which ignored the cascade) and reports the environment it actually resolved.
- **CLI `validate`** counts variables present only in the process environment, including with `variables_order = "GPCS"`.
- **CLI `diff`** compares parsed values (`A="x"` equals `A=x`).
- **`ValidationException::errors()`** is populated by every factory.
- An invalid regular expression raises `ConfigurationException` instead of emitting a PHP warning and failing every value.

### Added

- `Dotenv::environment()` — environment resolved by `bootEnv()`.
- `EnvironmentVariable::$encrypted` and the `encrypted` key in `debug()`.
- `DOTENV_PRIVATE_KEY` is also read through `getenv()` (e.g. PHP-FPM with `clear_env = no`).
- Exceptions `EncryptionException`, `CacheException`, `ConversionException`, `ConfigurationException`.
- `Core\InterpolationContext`, `Core\EnvFileScanner`, `Core\EnvEntry`, `Security\EnvFileCipher`, `Security\CipherResult`, `Cache\CacheSnapshot`.
- CLI options `--env`, `--mode`, `--reveal`.
- `composer.json` `extra.kariricode` block: ARFA 1.3 Level 1 (P1, P4, P5), Spec V4.0.
- `phpstan.neon` (level 9, `src` + `bin`), `.php-cs-fixer.dist.php`, `.gitignore`, `LICENSE`.

### Changed — may require code changes

- **Exception types:** `Encryptor` and `KeyPair` throw `EncryptionException` (was `\InvalidArgumentException` / `\RuntimeException`); cache writes throw `CacheException`; `Base64DecodeProcessor` throws `ConversionException`. All extend `DotenvException`, which is now `abstract`.
- **Cache file format 2.** Caches written by 4.4 are ignored (files are parsed) until dumped again.
- `PhpFileCache::dump()` / `load()` take and return a `CacheSnapshot`.
- `dumpCache()` throws `CacheException` when called before any load.
- `CsvToArrayProcessor` rejects an empty separator (`ConfigurationException`).
- Environment names used by `bootEnv()` must match `[A-Za-z0-9][A-Za-z0-9_-]*`.
- `KeyPair`, `Encryptor` and `SchemaParser` are `final readonly`.

### Removed

- `ParseException::invalidLine()` and `ParseException::circularReference()` (never thrown).
- The `ifPresent()` tracking map in `EnvironmentValidator` (it never changed an outcome; behavior unchanged).

## [4.4.0] — 2026-02-28

CLI (`kariricode-dotenv`), `.env.schema` declarative validation, variable processors.

## [4.3.0] — 2026-02-28

Per-value AES-256-GCM encryption, `KeyPair`.

## [4.2.0] — 2026-02-28

OPcache-friendly cache, `bootEnv()` cascade loading.

## [4.1.0] — 2026-02-28

Fluent validation DSL with batch error reporting.

## [4.0.0] — 2026-02-28

Rewrite for PHP 8.4 and ARFA 1.3: zero dependencies, automatic type casting, immutable configuration.
