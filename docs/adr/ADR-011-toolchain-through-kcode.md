# ADR-011: Quality Gates through KaririCode Devkit 1.3.1

## Status

Accepted — V4.0.0

## Date

2026-12-06

## Context

The 4.0.0 tarball had a phpunit configuration, a PHPStan configuration
that ignored every MongoDB, Predis, Elasticsearch, OpenSearch and Redis
class, one test file, no lock, no mutation testing and no CI; it
required `kariricode/contract ^4.0`, which does not exist. The
repository was empty. Spec V4.3.3 §29.1 names eight gates and §32 a
pinned supply chain; the KaririCode libraries run them through
KaririCode Devkit (`kcode`).

### Prior Art

- kariricode/tenancy and kariricode/mapper: no QA tool in
  `require-dev`, no Docker or Makefile; kcode installs the toolchain
  pinned in `devkit.php` and runs it with the root configs.

## Decision

- `devkit.php` pins PHPUnit 11.5.56, PHPStan 2.3.7 with
  phpstan-strict-rules 2.1.2, phpstan-phpunit 2.1.4 and
  tomasvotruba/cognitive-complexity 1.2.0, Psalm 6.19.1, PHP-CS-Fixer
  3.95.27 and Infection 0.35.10, with `root_configs` on.
- `composer check` runs style, PHPStan (level max on `src` and `tests`,
  nothing ignored), Psalm (level 1), `kcode complexity`, the three suites
  and mutation testing; `composer security` validates the manifest,
  audits both locks and runs the secret scan; `composer sbom` writes the
  CycloneDX document.
- `require-dev` holds predis/predis, which the suites run against; CI
  installs ext-redis through setup-php for PhpRedisConnection's suite.
- The suites talk to no server: connections are recorded in memory, the
  drivers' clients are doubles, and a real Predis\Client runs over a
  scripted node. The end-to-end checks against Redis and Sentinel run
  outside the suites and are recorded in the QD-V433 record.
- Psalm 6.19 does not model PHP 8.4 interface properties and types
  `Redis::auth()` from phpredis 5; both are suppressed in `psalm.xml`
  with the reason.

## Consequences

### Positive

- Every contributor and CI run the same tools at the same versions.

### Negative

- Contributors install kcode once, and ext-redis for one suite.

## Alternatives Considered

- **A Redis service in CI:** real server checks on every push, at the
  cost of CI minutes and flaky network waits; kept out, as in the other
  libraries.

## References

- Spec V4.3.3 §29.1, §32; KaririCode Devkit 1.3.1.
