# QD-V4110-COMPLIANCE: kariricode/nosql

Quality record of version 6.1.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-29 on revision [`f1ab34fd7`](https://github.com/KaririCode-PHP/nosql/commit/f1ab34fd7630b18b56bc4897807d5d09eb08f3aa),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The next commit adds these results and changes nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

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
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 1,045 tests, 15,167 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 95.75% (2,007 of 2,096), domain 96.65% (1,501 of 1,553); branches: 98.71% (1,834 of 1,858), domain 98.53% (1,610 of 1,634); counted on a copy of `src/` in which the 58 unqualified calls of functions such as `substr()` have a leading backslash, because PHP 8.4 compiles each of them to two paths and the second one, a function of that name in the namespace, does not exist (a lower bound: 25 tests that Xdebug cannot follow in a useful time left out of the branch count) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 99%, 2,899 mutants, 7 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 46 tests, 12,167 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 426 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 99 run, 27 illustrative | pass |

## Reproduction

[CI run 52523165105](https://github.com/KaririCode-PHP/nosql/actions/runs/52523165105) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`. Xdebug 3.4.5 had one correction there, a bounds check that it lacks when a generator resumes and without which it can end the process.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-29, on revision
`786e962ba8788927122378ada96d6c25c11b03dc`. The reviewer is an AI agent (Claude) that wrote
two corrections of the code with their nine tests (in commit `786e962ba`: what `transaction()` does when a
listener throws, and the stack traces of the search clients), which the coordinating agent read line by
line before they went in, and the wording of the corrections it asked for, and none of the other changes.
Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | This review read the README, the changelog of 6.1.0, SECURITY.md, the guides, the three changed decision records and the changed parts of SPEC-001 against the code, and compared the code with 6.0.1: the five exceptions to the compatibility promise are the only new refusals, and the changelog, the README and a decision record name each of them. It had these texts corrected: the changelog opens with how to update, because `composer update kariricode/nosql` alone can stay at 6.0.1 without an error; the changelog, the README, the guide and SECURITY.md say when two persistent connections of one process share one socket and what this version changes there; the changelog names phpredis without its pools where a transaction left half-way took the writes of the next request; and the guide and SECURITY.md say that a username counts only with a password. |
| G3: a manual review for P0 issues | Accepted, no P0 | Persistent connections that differ in database and user never worked on each other's state, on Redis 7.4.12 and 8.12.2, through phpredis and four releases of Predis. A connection lost before any step of a watched transaction was reported, and nothing ran alone, twice or without its watch. Fourteen kinds of search answers that are cut short, malformed or missing sent a read to the next host and left a write open, and a scan or a count that lacked a shard failed. This review found one defect, which every release since 4.0.0 had: a listener of the events that threw during `transaction()` left the transaction open, and later writes were stored nowhere without an error. It was corrected before the release, with a test that fails without the correction. |
| G4: the declared levels have evidence | Accepted | `composer.json` declares ARFA 1.3 level 1 and ASVS 5.0 level 2, and the conformance tests pass. Every test that the ASVS map of SECURITY.md names exists, and the changed rows (pooled sockets, sockets left half-way, credentials in traces, names with a percent sign, missing shards) were tried on real Redis servers and on scripted search answers. Two rows now also name what remains: two persistent connections with the same parameters can share one socket, and the arguments in the trace of a failed search request can hold its Authorization header. The section on the supply chain matches the manifest, the lock file and the CI workflow. |

This review ran on Linux with PHP 8.4.27, ext-redis 6.4.0 and Predis 3.0 to 3.9, against Redis only: no MongoDB, Elasticsearch, OpenSearch, Valkey or Sentinel failover, and no mutation testing or instruction counts. CI runs the MongoDB and search suites and the mutation tests; it has no Redis server, so the 22 tests that need one are skipped there, and they passed here on both servers. One limit stays open: two persistent connections of one process with the same server, database and user share one socket, and with it one `watch()`, through Predis from 3.1 on and through phpredis without its pools; through phpredis, opening the second one now ends the `watch()` of the first, which 6.0.1 did not. The documents say so and ask for one shared connection. Six follow-up points are kept in a public issue. After the reviewed revision one test changed and no other file: it now gives MongoDB a host name that every version of the driver refuses, because the one it used before is refused by some versions only.
