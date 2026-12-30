# QD-V4111-COMPLIANCE: kariricode/nosql

Quality record of version 6.1.1 against KaririCode Specification 4.11.1 (§29.4).
The gates ran on 2026-12-29 on revision [`9244208f7`](https://github.com/KaririCode-PHP/nosql/commit/9244208f757c2b1e9bd66a3fc703e862ed5cd087),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.1; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 164 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 772 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 116 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | nosql-keyvalue: 9,656,539 opcache (-2.36%), 7,363,150 jit (-2.10%); nosql-search: 64,832,283 opcache (-2.03%), 56,903,239 jit (-1.97%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 1,046 tests, 15,169 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 95.75% (2,007 of 2,096), domain 96.65% (1,501 of 1,553); branches: 92.40% (1,823 of 1,973), domain 95.41% (1,599 of 1,676); counted on a copy of `src/` in which the 57 unqualified calls of functions such as `substr()` have a leading backslash, because PHP 8.4 compiles each of them to two paths and the second one, a function of that name in the namespace, does not exist (a lower bound: 20 tests that Xdebug cannot follow in a useful time left out of the branch count) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 99%, 2,899 mutants, 7 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 46 tests, 12,167 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 426 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 7 checks passed, 1 warning | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 99 run, 27 illustrative | pass |

The one warning of `kcode spec:check` says that this DevKit carries the rules of Specification 4.11.0. Version 4.11.1
changes no rule for this library: it adds the transition to Contract 3.0 (§32.4) and says how that package proves that
mutation does not apply to it.

## Reproduction

[CI run 52594492382](https://github.com/KaririCode-PHP/nosql/actions/runs/52594492382) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-29, on revision
`9244208f757c2b1e9bd66a3fc703e862ed5cd087`. The reviewer is an AI agent (Claude) that wrote
none of the changes, apart from the wording of the corrections it asked for. Another such agent had
reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | Every changed sentence was compared with the code and with runs of 4.1.0, 5.0.0, 6.1.0 and this commit under the tracing JIT. The changelog spoke of 127 host names; the fault came after 26 to 126 reads, also of one and the same host, and only for hosts that name a port. The decision holds with the corrected entry that this review handed in. |
| G3: a manual review for P0 issues | Accepted, no P0 | The one changed line was read. The script of its new test does not end on 6.1.0 and passes on this commit, on PHP 8.4.21 with the tracing JIT, and so do processes that share the OPcache. The two other calls that pass a result variable by name, in SentinelConfig and KeyValueCommandFailedException, gave the same results with and without the JIT, 600 calls each after three kinds of warm-up. |
| G4: the declared levels have evidence | Accepted | The change adds no type, no dependency and no state, so ARFA level 1 and ASVS level 2 still fit. No row of the ASVS map speaks of the reading of a host, and the rows on credentials and on TLS are not touched. |

The decision covers the commits after that revision as well: they add one correction of documents in the reviewer's own words and this record,
and change nothing else.

The review ran on PHP 8.4.21 for Linux, in single processes and in processes that share the OPcache, as the workers of a PHP-FPM pool do; PHP-FPM itself was not started. It did not repeat the whole test suite, the mutation tests or the benchmarks. It read the connection string that the library builds and opened no connection to MongoDB. Of the affected releases, 4.1.0, 5.0.0 and 6.1.0 were run; the others hold the same line.
