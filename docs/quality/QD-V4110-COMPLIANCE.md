# QD-V4110-COMPLIANCE: kariricode/dotenv

Quality record of version 5.1.2 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`9300edd64`](https://github.com/KaririCode-PHP/dotenv/commit/9300edd64158082f381407d23b23d0530e0f52a9),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 99 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 227 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 62 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | dotenv-resolve: 825,285 opcache (-4.73%), 359,434 jit (-1.43%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 504 tests, 4,869 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 99.31% (1,008 of 1,015), domain 99.09% (656 of 662); branches: 92.20% (851 of 923), domain 90.19% (570 of 632) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 94%, 1,150 mutants, 59 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 39 tests, 3,794 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 101 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 68 run, 34 illustrative | pass |

## Reproduction

[CI run 52354134998](https://github.com/KaririCode-PHP/dotenv/actions/runs/52354134998) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`9300edd64158082f381407d23b23d0530e0f52a9`. The reviewer is an AI agent (Claude) that wrote
none of the changes. Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | The earlier review checked the README, SECURITY.md, the CHANGELOG and the specifications against the code and asked for four corrections; all four are in place. This review read every line changed since then, the 5.1.2 CHANGELOG section and the opening, features and limits of the README; three stale statements in SPEC-001 are corrected. |
| G3: a manual review for P0 issues | Accepted, no P0 | No critical defect was found, and no source file changed since the earlier review, which encrypted and decrypted about 192,000 generated files without a changed value. This review ran the probes of encrypt, decrypt, validate and debug again, and the results match the documentation. |
| G4: the declared levels have evidence | Accepted | The declared levels, ARFA 1.3 level 1 and ASVS 5.0 level 2, are the same in composer.json, the README and SECURITY.md. The ASVS map was accepted by the earlier review, and its limit about stack traces is now stated; this review checked the remediation targets added for V15.1.1. |

The decision covers the commits after that revision as well: they add 3 corrections of documents in the reviewer's own words and this record,
and change nothing else.

The review did not run the full test suite or the static analysis; the gates of this record cover them. Windows, macOS and PHP-FPM were not tried. The debug command does not mask a value from the process when the name is stored encrypted only in a file that was not read, or when a later plain definition in the same file replaces the encrypted one. A schema file that starts with a byte order mark loses its first section without an error; save such files without one until this is corrected.
