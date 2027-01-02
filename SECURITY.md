# Security Policy — kariricode/dotenv

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0, target
level 2 (`extra.kariricode.asvs` in `composer.json`), KaririCode
Specification V4.11.1 §20–§24 and §32.

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Reporting a vulnerability

E-mail [security@kariricode.org](mailto:security@kariricode.org) with a description, the affected
version and a minimal reproduction. Do not open a public issue for
vulnerabilities.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Supported Versions

| Version | Status |
|---|---|
| 5.x | Supported |
| < 5.0 | Not supported |

## Threat Model

The loader runs at boot, before the application container, and turns
files on disk into configuration: secrets included. The deployment and
the files it ships are trusted to be what the operator wrote; the threats
are secrets leaking out of the process (into the repository, a cache file,
a log, a terminal), a tampered encrypted value, a file the loader did not
mean to read, and the process environment being overwritten silently.

```
.env, .env.local, .env.{env}, .env.{env}.local ──► DotenvParser ──► decrypt (AES-256-GCM)
          ▲                                                              │
          └── environment name (argument, configuration, APP_ENV)        ▼
cache file (PHP array, values encrypted when a key is set) ◄── EnvironmentVariable ──► $_ENV, $_SERVER, putenv()
```

| Threat | Control in this package | Residual risk | ASVS 5.0 |
|---|---|---|---|
| Secrets committed to the repository | Values can be stored as `encrypted:` (AES-256-GCM, a random 96-bit nonce per value); the CLI's `encrypt` changes no value the application loads and skips values with references, which encryption would freeze (ADR-004) | The key itself must stay out of the repository: `DOTENV_PRIVATE_KEY` belongs to the deployment's secret store | V11 Cryptography, V13 Configuration |
| A tampered or corrupted encrypted value | The GCM tag is verified on every decryption; a failure is `EncryptionException` (ENV_2751, ENV_2752), never a wrong plaintext | A wrong key and a tampered value fail alike, on purpose. The name of the variable is authenticated since 5.3, so two values cannot be swapped; who can write the file can still replace a value with plain text, or with one that an earlier release encrypted | V11 Cryptography |
| Plaintext secrets in the cache file | With a key configured, `dumpCache()` stores every value encrypted, including values interpolated from secrets; a cache written with a key is ignored without one (ADR-005) | Without a key the cache holds plaintext, like the `.env` files it replaces; only who may read each of those files may read it, so protect them with file permissions | V14 Data Protection |
| A stale or foreign cache served as configuration | The cache records every file of the cascade, present or absent, with path, mtime, size and inode, plus the strategy, the requested environment, the name filters and the identifier of the key; any mismatch, any malformed field and a file that was cut short fall back to parsing. With the right key, a value that does not open stops the load (ADR-005) | An in-place edit within the same second that keeps size and inode is not seen; deploy tools that replace files change the inode | V13 Configuration |
| Secrets in exception messages and logs | Messages name variables and files, never values, keys or payloads; the exception base escapes control and bidirectional characters, so a crafted name cannot forge a log line (ADR-010) | `debug()` returns raw values by design, for the application's own introspection; the CLI's `debug` masks encrypted values, and values that refer to one, also when the process supplies the value of that name, unless `--reveal`. When PHP's `zend.exception_ignore_args` is off, its default without a `php.ini`, a stack trace hides the arguments of this package's methods (`#[\SensitiveParameter]`), also from a tool that dumps the objects among them (`getTrace()`), not those of your processors and rules or of PHP's functions | V16 Security Logging and Error Handling |
| Secret material copied by tooling | `example:generate` writes names only and drops multiline values entirely; only the owner may read the file that `decrypt` writes | Values the operator pastes into an example by hand; files that a release before 5.3 decrypted keep the mode they have | V14 Data Protection |
| Path traversal through the environment name | An environment name must match `[A-Za-z0-9][A-Za-z0-9_-]*` before it becomes part of a file name, whether it comes from the argument, the configuration, `APP_ENV` in the process or `APP_ENV` in a file (ADR-007) | None known | V5 File Handling |
| A file silently replacing the deployment's environment | `LoadMode::Immutable`, the default, refuses a file value for a variable the process already defines (ENV_2711); `SkipExisting` keeps the process value and makes references see it (ADR-006) | `Overwrite` replaces process values by design; choose it for local development only | V13 Configuration |
| A request header taken for a variable: PHP stores the header `Proxy` in `$_SERVER` as `HTTP_PROXY` | The load modes, references, validation and `env()` take a name that starts with `HTTP_` from the files, from the process itself or from `$_ENV`, never from the request (ADR-006) | Under plain CGI the headers are the process environment. Where PHP fills `$_ENV` from the request, a header with the text of the file makes `env()` give its default; `get()` is not affected. Other names of a request, such as `CONTENT_TYPE` and `REMOTE_USER`, count as set by the process: do not use them for variables | V13 Configuration |
| Malformed `.env` content | Syntax errors are `ParseException` with the file and line, and no variable of the load is published; allow and deny lists limit which names are loaded | A denied variable is still visible to `${NAME}` references in the same file (SPEC-001 §10) | V2 Validation and Business Logic |

## ASVS 5.0 requirement map

The target is level 2 (`extra.kariricode.asvs`). ASVS verifies applications, so each
row names what the package does toward a requirement and what stays with the
application; the threat model above gives the reasoning. Requirement texts:
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V2.2.1 input validation | 1 | the schema and `EnvironmentValidator` check presence, type, allowed values, ranges and patterns; allow and deny lists limit which names load; syntax errors stop the load with file and line | declare a schema for every variable the application reads | `schemaValidationFails`, `aHeaderNeverLeavesItsRulesToTheSectionAbove`, `allowedValuesFails`, `allowListFilters`, `denyListFilters` |
| V5.3.2 file paths from trusted data | 1 | an environment name must match `[A-Za-z0-9][A-Za-z0-9_-]*` before it becomes part of a file name, wherever it comes from | — | `anInvalidNameFromAFileIsRejected`, `anInvalidProcessNameIsRejectedEvenWhenAFileNamesAnother` |
| V11.2.1 validated implementations | 2 | encryption runs through OpenSSL (`openssl_encrypt`, `openssl_decrypt`) | ship ext-openssl where values are encrypted | `EncryptorTest` |
| V11.2.3, V11.3.2 approved cipher, 128-bit security | 1–2 | AES-256-GCM with a 256-bit key; keys of another length are refused | — | `encryptDecryptRoundTrip`, `invalidKeyLengthThrows`, `fromPrivateKeyRejectsInvalidLength` |
| V11.3.3 authenticated encryption | 2 | the GCM tag is checked on every decryption; a wrong key, a tampered value and a short payload all fail, never with a wrong plaintext | — | `wrongKeyFailsDecryption`, `corruptedPayloadThrows`, `anAlteredPayloadIsRefusedWithTheRightKey`, `aPayloadThatIsNotBase64OrTooShortIsMalformed` |
| V11.5.1 CSPRNG | 2 | keys (256 bits) and nonces (96 bits, one per value) come from `random_bytes()` | — | `differentNoncesProduceDifferentCiphertexts` |
| V13.3.1, V13.3.2 secrets management | 2 | values can be committed as `encrypted:`; `encrypt` changes no value the application loads and leaves references alone; the key comes from the configuration or from `DOTENV_PRIVATE_KEY` in the process environment | keep `DOTENV_PRIVATE_KEY` in the deployment's secret store and give it only to the process that boots | `encryptingNeverChangesWhatTheApplicationLoads`, `valuesThatInterpolateAreLeftAsWritten`, `aKeyFromTheProcessEnvironmentAloneIsUsed` |
| V14.2.4 sensitive data controls | 2 | with a key set, the cache stores every value encrypted, interpolated ones included, and a cache written with a key is ignored without one; a stale or malformed cache is never served; the cache is readable only by who may read every file that it was built from, and the file that `decrypt` writes only by its owner; `example:generate` copies names only and the CLI masks encrypted values, and values that refer to one, also when the process supplies the value of that name, unless `--reveal` | restrict read and write access to `.env*` files and to the directory of the cache file, which is PHP the loader includes | `cacheNeverStoresPlaintextWhenAKeyIsConfigured`, `encryptedCacheIsIgnoredWithoutAKey`, `theCacheIsReadableByWhoMayReadEveryFile`, `onlyTheOwnerMayReadWhatDecryptWrites`, `bootEnvCacheIsInvalidatedWhenACascadeFileChanges`, `aFileWithOneBrokenFieldIsIgnored`, `debugMasksEncryptedValuesUnlessRevealed`, `debugMasksEveryValueBuiltFromAnEncryptedOne`, `debugMasksWhatTheProcessSuppliesForAnEncryptedName`, `exampleGenerateNeverCopiesMultilineBodies` |
| V15.1.2 SBOM | 2 | `composer.lock` committed; `composer sbom` writes CycloneDX 1.5; `composer audit` covers both locks (see Supply Chain) | keep the application's own inventory | CI, `composer sbom` |
| V16.4.1 log injection | 2 | the exception base escapes control and bidirectional characters, so a crafted name cannot forge a log line | — | `controlCharactersInANameCannotForgeALogLine` |
| V16.5.1 generic error messages | 2 | messages name variables and files, never values, keys or payloads; the CLI reports a failed decryption without a trace; the methods that receive a value or a key keep it out of stack traces | do not print `debug()` output, which holds raw values; set `zend.exception_ignore_args=On` | `everyFactoryCarriesItsCodeFamilyAndMessage`, `theLibrarysCallsShowNoValueAndNoKey`, `decryptWithWrongKeyExitsOneWithACleanMessage` |
| V16.5.3 fail securely | 2 | a syntax error, a failed decryption or, in `LoadMode::Immutable` (the default), a file value for a variable the process already defines stops the load with an exception: `$_ENV`, `$_SERVER`, `putenv()` and `get()` keep what they held before it | let the exception end the boot, also the one of a schema, which is checked after the load; leave `Immutable` on in production | `aLoadThatFailsPublishesNothing`, `aFailedReloadKeepsTheValuesOfTheLoadBefore`, `aVariableOnlyTheProcessEnvironmentHoldsIsPreExisting`, `ProcessEnvironmentTest` |

## Supply Chain

- Runtime dependencies are `kariricode/contract`, interfaces only, and
  `kariricode/exception`, which builds on the contract alone; ext-openssl,
  bundled with PHP, is suggested for encryption.
- `composer.lock` is committed, resolved from Packagist with a clean
  Composer home, with no path repository.
- `composer security` validates the manifest and the lock, audits the
  runtime lock and the toolchain lock (`.kcode/composer.lock`) for
  advisories, and scans the tree for secrets with `kcode secret:scan`,
  which has no allow marker: a test sample that would read as a
  credential is split at the URL scheme or built from two literals. It
  ends with the fail-closed tests.
- `composer sbom` writes a CycloneDX 1.5 document; CI keeps it as a build
  artifact.
- The toolchain is pinned in `devkit.php`; CI installs kcode with a verified
  checksum, pins every action by its full commit SHA and runs the
  dependency review on pull requests.
- Release tags are created by the maintainer (Spec V4.11.1 §32).

## Hardening checklist for applications

- Keep `DOTENV_PRIVATE_KEY` in the deployment's secret store, never in a
  committed file.
- Commit encrypted values only; keep `.env.local` and `.env.*.local`
  out of the repository.
- Configure the key before dumping the cache, and dump it on the target
  host, in the deploy step.
- Restrict read access to `.env*` files and to the cache file.
- Leave `LoadMode::Immutable` on in production.
- Do not give a variable a name that starts with `HTTP_`, or one such as
  `CONTENT_TYPE` and `REMOTE_USER`: PHP uses these names for the request.
- Do not log or print `debug()` output; it contains raw values.
- Set `zend.exception_ignore_args=On` in production, as `php.ini-production` does:
  without it a stack trace shows the values your own processors and rules receive.

## References

- OWASP ASVS 5.0: https://owasp.org/www-project-application-security-verification-standard/
- NIST SP 800-38D, Galois/Counter Mode (GCM): https://csrc.nist.gov/pubs/sp/800/38/d/final
- CWE-209, Generation of Error Message Containing Sensitive Information: https://cwe.mitre.org/data/definitions/209.html
- CWE-22, Path Traversal: https://cwe.mitre.org/data/definitions/22.html
