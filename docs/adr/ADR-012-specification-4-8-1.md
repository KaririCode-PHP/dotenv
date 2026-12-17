# ADR-012: Specification 4.8.1: One Rule per Named Constructor, Typed Failure Data, Names That Do Not Ask

## Status

Accepted — V5.1.0; amends ADR-010 (the named constructors of the catalogue)

## Date

2026-12-17

## Context

KaririCode Specification 4.8.1 gives a failure class its shape (§8.4,
E-073, E-074): one named constructor per rule, none taking a part of its
text from its caller; what a handler needs in typed properties; the
constructor private, or, where a class inherited the public constructor of
its `kariricode/exception` base, declared with
`@deprecated <version> Private in <next major>` in the next minor release
(`kariricode/exception` ADR-006). A message never repeats a rejected value
(E-047). A name that asks a question returns `bool` (§18, E-089), and an
inline override of an analyser names the tool limitation beside it (E-077).

In 5.0.0 `EncryptionException::encryptionFailed($reason)` wrote OpenSSL's
error into its message and `ValidationException::schemaViolation($message)`
took the whole text from `SchemaParser`, and the survey of the
specification counted the package among those that did (proof checklist
E23). Four messages repeated the value they rejected: the environment name,
the variable name of a `.env` line, the value of a command-line option and
the regular expression of a `matchesRegex()` rule. Seven of the eight
classes inherited the public constructor of their base, and none gave a
handler typed data but `ValidationException::errors()`.
`EnvironmentValidator::isInteger()`, `isBoolean()` and `isNumeric()` add a
rule and return the validator, though their names ask a question. Two
inline `@var` tags in `DotenvParser` changed nothing, and three in `Dotenv`
gave the reason but not the tool limitation.

## Decision

1. **One rule per named constructor, no rejected value.**
   `EncryptionException::encryptionRefused($opensslError)` keeps OpenSSL's
   error out of the message; `ValidationException::unknownSchemaType($variable)`
   names the variable and not the type; `ConfigurationException::environmentNameInvalid()`,
   `optionValueNotAllowed($option, $allowed)` and `invalidRegex($pattern)`
   and `ParseException::variableNameInvalid($lineNumber, $filePath)` state
   their rule without the value they rejected. The six they replace are
   deprecated until 6.0.0 and keep their behaviour.
2. **Typed failure data.** `CacheException::$path`,
   `ConfigurationException::$option`, `$allowed` and `$pattern`,
   `ConversionException::$expected`, `EncryptionException::$opensslError`,
   `FileNotFoundException::$path`, `ImmutableException::$variable` and
   `ParseException::$lineNumber` and `$filePath`, all
   `public private(set)`, set by the named constructor after `new self`.
3. **Constructors.** The seven classes that inherited the public
   constructor of their base declare it with
   `@deprecated 5.1.0 Private in 6.0.0`; `ExceptionShapeTest` lists them.
4. **Names that do not ask.** `EnvironmentValidator::integer()`,
   `boolean()` and `numeric()` add the rules; `isInteger()`, `isBoolean()`
   and `isNumeric()` delegate to them, deprecated until 6.0.0 renames them
   (§33). `ExceptionShapeTest` lists the three.
5. **Inline overrides.** The two tags of `DotenvParser` go; the three of
   `Dotenv` stay, naming the Psalm limitation: `MixedAssignment` for a value
   a caster or processor returns, and stubs that give `getenv()`,
   `$_SERVER` and `$_ENV` string keys where PHP gives a numeric name an
   integer key.
6. **A resolver lane.** Components read the environment through
   `DotenvEnvironmentResolver` (ADR-011) and may do so on the requests they
   serve; loading the files runs once, at boot. `dotenv-resolve` makes
   1,000 reads per pass, a fifth of them of a name that is not defined,
   reads every value (E-094) and fails when the total differs from the
   expected one. Instructions per steady pass on PHP 8.4.28,
   `tools/quality/devkit-instructions.json`:

   | Mode | 5.1.0 (baseline) | 5.0.0, same lane |
   |---|---|---|
   | opcache | 855,692 | 854,054 |
   | jit | 368,242 | 364,202 |

   The resolver's code did not change; the difference, 2 to 4 instructions
   per read, comes from the code around it. The runs set
   `opcache.file_update_protection=0` through `PHP_INI_SCAN_DIR`: with its
   default of 2 seconds, Devkit 1.9.0 can count about 240,000 more
   instructions in the first lane of a run.
7. **What waits for 6.0.0.** A class for each failure (`ExceptionShapeTest`
   lists the classes with several codes), the private constructors, and the
   removal of the deprecated members.

## Consequences

- A handler reads the file, the line and the option from typed
  properties; messages are not part of the compatibility promise (§32.3).
- A `.env` file with a malformed name, a schema with an unknown type or an
  invalid regular expression no longer puts the rejected text into a log.
- A 5.0 caller of `new`, of the deprecated named constructors and of
  `isInteger()`, `isBoolean()` and `isNumeric()` keeps working until 6.0.0.
- `composer perf-cachegrind` gates the cost of a resolver read, where
  Valgrind is installed.

## Alternatives Considered

- **Private constructors in 5.1.0.** Rejected: `new` on the seven classes
  would break inside 5.x (§32.3).
- **Record `isInteger()` and its siblings as imposed by vlucas/phpdotenv,
  whose validator uses the same names.** Rejected: §18 accepts a name an
  implemented interface, a protocol or a specification imposes, and this
  package implements none of phpdotenv's.
- **Keep the rejected names, quoted.** Rejected: E-047 keeps rejected
  values out of messages, and a malformed `.env` line can hold a secret.

## References

- KaririCode Specification 4.8.1 §8.4, §13.4, §18, §29.2, §32.3, §33;
  errata E-047, E-073, E-074, E-077, E-078, E-089; proof checklist E23.
- `kariricode/exception` SPEC-001 §4; its ADR-006.
- ADR-005, ADR-008, ADR-010, ADR-011.
