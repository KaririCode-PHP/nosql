# Contributing to KaririCode NoSQL

Part of the KaririCode Framework. Contributions follow **ARFA 1.3 (Level 1)**
and the **KaririCode Specification V4.3.3**. A pull request is mergeable only
when `composer check` passes.

## Requirements

- PHP 8.4+ and Composer 2
- The redis extension (phpredis 6.1 or later) for PhpRedisConnection's
  suite
- [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`)
  1.3.1, checked against its published SHA-256; pcov or Xdebug for mutation
  testing

There is no QA tool in `require-dev`, no Docker and no Makefile: kcode
installs the toolchain pinned in `devkit.php` into `.kcode/` and runs it
with the configs committed at the root (ADR-011). `require-dev` holds
only predis/predis, which the suites run against.

```bash
git clone https://github.com/KaririCode-PHP/nosql.git
cd nosql
composer install     # the runtime and Predis, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan
```

## Quality Gates

| Gate | Command | Must report |
|---|---|---|
| Tests | `composer test` (`kcode test --testsuite=unit` for one suite) | OK, no warnings, notices, risky tests or deprecations |
| Conformance | `composer test-conformance` | OK |
| PHPStan, level max, strict and PHPUnit rules, cognitive complexity ≤ 15, `src` and `tests` | `composer phpstan` | `[OK] No errors` |
| Psalm, error level 1 | `composer psalm` | `No errors found!` |
| PER Coding Style | `composer cs-check` (`composer cs-fix` to apply) | 0 files to fix |
| Complexity (§13) | `composer complexity` (`kcode complexity`) | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4; `tools/complexity-baseline.json` may only shrink |
| Mutation testing | `composer mutation` | MSI ≥ 80 and covered MSI ≥ 80 |
| Security | `composer security` (`kcode secret:scan`) | valid manifest and lock, no advisories in either lock, no secrets |
| SBOM | `composer sbom` (`kcode sbom`) | CycloneDX 1.5 written to `sbom.cdx.json` |

A surviving mutant is either killed with a test or documented as equivalent
in the QD-V433 record. The `fail-closed` group
(`kcode test --group=fail-closed`) holds the cases of SPEC-001 §9.4.

## Code Standards

1. `declare(strict_types=1)` in every file; one class, interface, enum or
   trait per file.
2. Concrete classes are `final`; values, the client and the registry are
   `final readonly`.
3. No `toArray()`/`fromArray()`/`jsonSerialize()`, no getters without logic
   (public readonly properties instead), no Manager/Helper/Util names, no
   duck typing (`method_exists()` and its kin), no `object` parameters.
4. No shared mutable state (Spec V4.3.3 §12): the only mutable state is
   each driver's open client, and the conformance suite lists it.
5. A command is built in protocol order as a `Command`; keys are `Key`
   values, so the prefix applies (ADR-012, ADR-015). A new command gets a
   method in its group, a decoder in `Replies` when its reply type is new,
   a line in `CommandMappingTest` and a line in the end-to-end check.
6. Replies are decoded by the Redis command reference and never cast:
   anything else throws `UnexpectedReplyException`.
7. Every exception carries a code from block NS 6200–6399, implements
   `Exception\NoSqlException` and belongs to one kariricode/contract
   family through its kariricode/exception base (ADR-006); `src` throws no
   SPL exception, and messages never contain values, keys or credentials.
8. Only the drivers reach phpredis and Predis; PSR-14 is imported only by
   the client. PSR interfaces come from direct requirements.
9. Patterns anchor with `\A` and `\z`; comparisons are strict.
10. Calls with three or more arguments name them (Spec V4.3.3 §30);
    methods take at most four parameters, with option values where
    Redis takes options together.

### Documentation

- Every type has a docblock with its role, preconditions, thread safety,
  side effects, an example and references (Spec V4.3.3 §17).
- No tautological docs ("Gets the…", "Represents a…") and no
  `{@inheritDoc}`.

### Testing

- Every behaviour change comes with a test; every bug fix with a regression
  test, and the defect is reproduced on the previous code first.
- The suites need no server: the client runs over a recording
  connection, the drivers over doubles of `\Redis` and
  `Predis\ClientInterface`, and the integration suite runs a real
  `Predis\Client` over a scripted node connection.
- Changes to a driver or to a command are also run against a local Redis
  through both drivers before release (QD-V433 §2).
- Build exceptions inside a test, not in a data provider, so coverage and
  mutation testing attribute them to it.

## Architecture Decisions

Read `docs/adr/` before structural changes. New decisions get an ADR named
`ADR-NNN-title.md` with the sections Status, Date, Context (with Prior
Art), Decision, Consequences (Positive, Negative), Alternatives Considered
and References.

## Pull Request Process

1. Branch from `main`.
2. Write the failing test first.
3. Implement, then run `composer check`.
4. Add an entry under `[Unreleased]` in `CHANGELOG.md`.
5. Reference the ADRs and SPEC sections your change touches.
