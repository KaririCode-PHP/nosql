# QD-V433-COMPLIANCE: kariricode/nosql 4.0.0

- **Status: PASS** (automated gates)
- **Date:** 2026-12-06
- **Component:** kariricode/nosql 4.0.0, the Key-Value family; kariricode/contract ^2.12 (2.12.1 locked), kariricode/exception ^2.0.3 (2.0.3 locked), psr/event-dispatcher ^1.0 (1.0.0 locked); ext-redis (phpredis 6.1 or later) and predis/predis ^3.0 suggested
- **Standards:** KaririCode Spec V4.3.3 §29 (gates) and §32 (supply chain); ARFA 1.3 level 1 (Structural); OWASP ASVS 5.0 level 2
- **Authors:** Walmir Silva <walmir.silva@kariricode.org>

Every automated gate of §29.1 passes, locally (§1) and in CI: run
[47677255600](https://github.com/KaririCode-PHP/nosql/actions/runs/47677255600)
passed the gates on PHP 8.4.28 and the suites on PHP 8.5.13 with the
lowest dependencies Composer resolved there (kariricode/contract 2.12.0,
kariricode/exception 2.0.2, psr/event-dispatcher 1.0.0, predis/predis
3.3.0, psr/http-message 1.0), at `42da823`. The status turns FAIL if a
gate fails. PASS covers the automated gates (G1, G4, G5, G6); G3 needs a
second reviewer (§9). No score is assigned (E-006). This is the first
quality record of the package: the 4.0.0 tarball it is built on had no
`require-dev`, no lock, no CI, no mutation testing and one test file,
and required kariricode/contract ^4.0, which does not exist.

## 1. Gates (Spec V4.3.3 §29.1)

Measured locally on 2026-12-06 (§3).

| Gate | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Tests | `composer test` | all pass, no warning, notice, deprecation or risky test | 518 tests: unit 474, integration 9 (a real `Predis\Client` over a scripted node connection: prefixed commands and typed replies, an error reply, transactions that run, fail inside EXEC and abort on WATCH, a consumer group, a broken connection reopened, events, the registry's health check), conformance 35; the `fail-closed` group holds 197 of them | pass |
| Conformance | `composer test-conformance` | all pass | 35 tests: `ArfaConformanceTest` 32 (30 rules and 2 documentation checks, §4), `CodeBlockRegistryTest` 3 | pass |
| PHPStan | `composer phpstan` | level max on `src` and `tests`, strict and PHPUnit rules, cognitive complexity ≤ 15 | 0 errors | pass |
| Psalm | `composer psalm` | level 1 on `src`, no baseline | 0 errors; `#[\Override]` required; two handlers in `psalm.xml`, both tool limitations of Psalm 6.19 (§7): `NoInterfaceProperties`, and `PossiblyInvalidArgument` on `Redis::auth()`; no `@psalm-suppress` in `src` | pass |
| Coding standard | `composer cs-check` | PER-CS (E-045, E-046) | 0 of 57 files to fix | pass |
| Complexity | `composer complexity`, `composer phpstan` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4 per method of `src`; cognitive ≤ 15 (§13) | 355 methods; no accepted breach (empty baseline); two notices of the soft budget of 10 public methods, on the `SortedSetCommands` (19) and `HashCommands` (16) interfaces (§7) | pass |
| Mutation | `composer mutation` | MSI ≥ 80 and covered-code MSI ≥ 80 (§19.4) | 1088 mutants: 1084 killed, 3 errored and 1 timed out (detected), none escaped; MSI 100 %, covered-code MSI 100 %; mutation code coverage 100 % (§8) | pass |
| Security | `composer security` | valid manifest and lock, no advisory, no secret | manifest and lock valid; no advisories in the lock or in `.kcode/composer.lock`; `kcode secret:scan` 0 findings (self-test ok) | pass |

Line coverage of `src` by the unit and integration suites is 99.70 %
(670 of 672 lines, 241 of 243 methods; PCOV). The two lines left are the
checks that throw `ConfigurationException` 6371 when the redis
extension or predis/predis is missing, which cannot run while the
suites have both; §29.1 sets no coverage budget, mutation testing is the
gate (§8).

`composer sbom` (`kcode sbom`) writes a CycloneDX 1.5 document; the one
CI keeps as a build artifact lists 3 runtime components
(kariricode/contract 2.12.1, kariricode/exception 2.0.2,
psr/event-dispatcher 1.0.0) and 114 development components (the
toolchain `kcode init` installed, predis/predis 3.8.0, psr/http-message
2.0).

The suites also pass with the lowest versions the constraints allow:
kariricode/contract 2.12.0, kariricode/exception 2.0.2,
psr/event-dispatcher 1.0.0, predis/predis 3.0.0 and psr/http-message
1.0 (518 tests).

## 2. End-to-End Verification

The suites need no server (CONTRIBUTING.md). The package was also run
against real servers on 2026-12-06: Redis 7.0.15 on 127.0.0.1:6390
without authentication, a second Redis 7.0.15 with `requirepass` and an
ACL user, and Redis Sentinel 7.0.15 monitoring the first as `mymaster`;
PHP 8.4.28 with phpredis 6.3.0 and Predis 3.8.0, the locked version.

| Check | Result |
|---|---|
| Every method of the key-value contracts (107), through `RedisKeyValueClient` under the prefix `app:`, on both drivers, results compared | identical on phpredis and Predis, except the stream entry ids, which the server assigns from its clock; HEXPIRE and HTTL, which Redis 7.0 does not have (they need 7.4), came back on both drivers as `CommandFailedException` 6260 of kind ERR |
| The same run with Predis 3.0.0, the lowest version allowed, and psr/http-message 2.0 | identical results |
| Predis with psr/http-message 1.0 | every Predis 3 release checked (3.0.0, 3.8.0) stops with a fatal error when it opens a connection: its stream class is incompatible with psr/http-message 1, which its constraint accepts (SPEC-001 L-7); the suites open no stream and pass |
| Transactions, both drivers | three commands returned one reply each; INCR on a string inside EXEC threw 6262 and the SET queued before it ran; an unknown command refused while queuing threw 6260 and nothing ran (DISCARD); a key watched and changed from another connection threw 6263 and kept the other connection's value; WATCH then UNWATCH let the transaction run |
| Prefix | on both drivers, DBSIZE under a prefix refused (6265), SCAN returned the keys with the prefix stripped, and `execute()` sent a command the typed API lacks; with phpredis, two clients on one connection under `tenant:acme:` and `tenant:globex:` each scanned only their own key (README §5) |
| Sentinel, both drivers | the master was found with the first Sentinel down and the second answering; an unknown service threw 6202 |
| Authentication, both drivers | an ACL user and password connected; a wrong password threw 6200, with the server's WRONGPASS reply kept in the previous exception only; database 99 threw 6200; a refused port threw 6200 |
| Persistent connections, both drivers | databases 1 and 2 on one server kept their own SELECT (each read its own value) |
| `ConnectionRegistry::healthCheck()` | true for the running server, false for a refused port |
| README examples, run outside the repository as printed, with `zend.assertions=1` | the PHP examples of §3 to §8 and §10 pass; the other sections hold no PHP |

Each defect the CHANGELOG lists as fixed was reproduced on the 4.0.0
tarball's own classes, against the same Redis 7.0.15, before it was
written down: with a prefix, Predis wrote a stream entry that `xLen()`
counted and `xRange()` did not return; `set()` with a TTL of 0 left the
key with no expiry; phpredis `incr()` on a string returned 0;
`RedisStreamHelper::ensureGroupExists()` returned normally on a client
with no connection; Sentinel discovery failed against a healthy Sentinel
(the ArgumentCountError of phpredis 6 swallowed); `lInsert()` with
`'before'` inserted after the pivot; a WATCH abort returned an empty
list on both drivers, and INCR failing inside EXEC threw nothing while
the command queued after it ran; the logging middleware recorded no command of a
SET and a GET; three `isConnected()` calls sent three PINGs. The
tarball's persistent sockets keyed by host and port only are a finding
of its code, not a reproduced failure (CHANGELOG, Security).

Not verified end to end: Valkey, and HEXPIRE and HTTL on a server that
has them (Redis 7.4, Valkey 9.0); their replies are checked by the unit
suites (SPEC-001 L-8).

## 3. Environment and Metadata

| Item | Value |
|---|---|
| Runtime | PHP 8.4.28 CLI, PCOV 1.0.12, phpredis 6.3.0 |
| Servers (§2) | Redis 7.0.15 and Redis Sentinel 7.0.15, the Ubuntu 24.04 packages |
| Toolchain | KaririCode Devkit 1.3.1 with the root configs (ADR-011): PHPUnit 11.5.56, PHPStan 2.3.7 with phpstan-strict-rules 2.1.2 and phpstan-phpunit 2.1.4, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.10, tomasvotruba/cognitive-complexity 1.2.0; `kcode complexity`, `kcode secret:scan` and `kcode sbom` from the devkit |
| Lock | `composer.lock` resolved from Packagist with a clean Composer home; no path repository |
| `require-dev` | predis/predis ^3.0 (3.8.0, with psr/http-message 2.0): the driver the suites run against; no QA tool |
| CI | the gates on PHP 8.4 with ext-redis; the suites on PHP 8.5 with ext-redis and the lowest dependencies; dependency review on pull requests; actions pinned by commit SHA |
| `extra.kariricode` (gate G4, errata E-044) | `arfa` 1.3 level 1, `asvs` 5.0 level 2, `spec` 4.3.3, `error-code-range` NS 6200–6399 |
| Error codes | `NoSqlCode`, 13 codes in 6200–6373, prefix NS; the installed kariricode/exception 2.0.3, the lowest version allowed, lists the block as claimed, with its codes (§9) |

## 4. Conformance Rules (§29.2)

`ArfaConformanceTest` checks, on every source file unless noted:

| Rule | Reference |
|---|---|
| Every source file is strict and declares exactly one named type | §25, PSR-4 |
| Docblocks meet the five comment criteria (C1 role; Preconditions, Thread-safety, Side effects, Example, References) | §17 |
| Section markers are 72 columns wide (sources and tests) | §25 |
| Concrete classes are final | §5 |
| Values (13: `Command`, `Key`, the connection parameters and `SentinelConfig`, the option values, `PendingEntry`, `StreamInfo` and the two events) are final readonly | §5.2 |
| Readonly classes declare no property hooks | E-040 |
| Class constants are typed | §25 |
| Inheritance inside the package is at most two levels deep | §18 |
| No type keeps mutable static state | §5, §12 |
| Names and methods avoid the forbidden patterns (Interface suffix, Manager/Helper/Util, toArray/fromArray/jsonSerialize, magic accessors) | §18, E-001 |
| Public methods are not bare getters or setters | §18 |
| Regular expressions anchor the end with `\z`, never `$` | §24 |
| Call sites with three or more arguments name them (the printf family is exempt) | §30 |
| Contracts are interfaces (12) | §5, §31 |
| Enums are backed only with a written external contract: `Aggregate`, `ListPosition` (Redis keywords), `NoSqlCode` | E-003 |
| Every directory is a namespace segment | PSR-4 |
| Error codes are unique and inside the reserved block | §8 |
| Exceptions are built only by their named constructors; nothing throws an uncoded exception | §8 |
| Every concrete exception (7) belongs to exactly one contract family, implements the package marker and extends a kariricode/exception base | §8.4 |
| `composer.json` declares the ARFA, ASVS and Spec versions and the code range; the runtime requirements are exactly PHP, kariricode/contract, kariricode/exception and psr/event-dispatcher; ext-redis and predis/predis are suggested; `require-dev` holds predis/predis only | §29.3 G4, E-044, §31 |
| Namespaces from outside the package are imported only where they belong: kariricode/exception by `Exception\`, Predis by `PredisConnection`, PSR-14 by `RedisKeyValueClient` | §31 |
| The drivers are final and implement `RedisConnection`; only `PhpRedisConnection` reaches phpredis | ADR-003 |
| The client and the registry are final readonly | §5.2, §12 |
| Services keep no mutable state outside the documented exception: each driver's open client | §12, ADR-003 |
| Every PSR interface the sources import comes from a direct requirement | §31 |
| No duck typing or debugging calls (`method_exists`, `property_exists`, `is_callable`, `call_user_func`, `error_log`, dumps) | §30 |
| No method takes an `object` parameter | §30 |
| `composer.json` exposes the eight quality gates | §29.1 |
| Supply chain is pinned: lock committed, CI actions by commit SHA | §32 |

Two further tests check the documentation: 16 ADRs with the seven
canonical sections, this record's status line, the SECURITY.md sections
and the CHANGELOG headings; and that the README, SECURITY.md,
CONTRIBUTING.md, the ADRs, the SPEC, this record and the sources cite
Spec V4.3.3.

`CodeBlockRegistryTest` checks that `NoSqlCode` is a valid code table,
that the installed CODE-BLOCKS.md lists 6200–6399 under NS for this
package, as claimed or released, with no other row overlapping it, and
the documented sub-ranges.

## 5. Error Model (§8)

Every exception implements the marker `NoSqlException`, which declares
`$errorCode` (ADR-006): `ConnectionException` (Runtime; 6200 to 6202),
`CommandFailedException` (Runtime; 6260, with `$command` and `$reply`),
`UnexpectedReplyException` (Protocol; 6261), `TransactionException`
(Runtime; 6262, 6263), `ArgumentException` (Validation; 6264, 6265),
`ConfigurationException` (Configuration; 6370, 6371, 6373) and
`ConnectionNotFoundException` (NotFound; 6372). `getCode()` is the
`NoSqlCode` number; messages start with `[NS_<code>]` and name commands,
endpoints, options, types and sizes, never values, keys or credentials
(E-047). An error reply is named by its kind, the reply's first word
when it is an upper-case code; the server's text, which can repeat keys
and arguments (an unknown command's first arguments, a NOGROUP reply's
key, both seen on Redis 7.0.15), is kept in
`CommandFailedException::$reply`. The driver's own exception is the
previous one.

## 6. Security Controls (ASVS 5.0, level 2 declared)

| Control | Test |
|---|---|
| Arguments as separate bulk strings, never command text (V1.2.4) | `CommandMappingTest` (every command), `PredisStackTest` |
| Scripts from the application only (V1.3.2) | documented; KEYS under the prefix in `CommandMappingTest` |
| The prefix on every key, Lua KEYS entry and channel; SCAN literal; DBSIZE and FLUSHDB refused under a prefix (V8.4.1) | `RedisKeyValueClientTest`, `CommandMappingTest`, `PredisStackTest` |
| Errors thrown, never turned into values (V16.5.3) | the `fail-closed` group (197 tests) |
| No values, keys or credentials in messages, dumps and events; the server's text out of messages (V16.2.5, E-047) | `ExceptionsTest`, `KeyValueConnectionParamsTest`, `RedisKeyValueClientTest::everyCommandAnsweredIsReportedWithoutKeysOrValues` |
| Persistent sockets keyed by database and user (V8.4.1) | `PhpRedisConnectionTest`, `PredisConnectionTest`; §2 |
| No shared mutable state (V15.4) | the conformance rules on static and service state |
| No secrets committed | `kcode secret:scan` and its self-test |

TLS to the store (V12.3.1) is not offered in 4.0.0 (SPEC-001 L-3).
SECURITY.md keeps the threat model, the residual risks and the
supply-chain controls.

## 7. Judgment Calls

| Topic | Decision | Reason |
|---|---|---|
| Scope | the shared core and the Key-Value family; the Document and Search families stay in the design, with their codes kept, and are released each once verified against its server | the tarball's 77 files had one test file; only Redis could be run end to end here (ADR-001) |
| Version | 4.0.0, the tarball's number | nothing was tagged or published, and the repository had no commits, so no released code carries the number |
| Command path | one client that builds every command and sends it through `rawcommand()` or a Predis raw command | the drivers' own methods cast, reorder and prefix differently; through the protocol both drivers send and return the same thing (ADR-012) |
| Values | strings; the serializers withdrawn | the same bytes on both drivers; no `unserialize()` in the package (ADR-014) |
| Key prefix | a client argument, applied by the client to keys, Lua KEYS and channels | Predis skipped its prefix on raw commands; one tenant per client on a shared connection (ADR-015) |
| Options | value objects where Redis takes options together (`Limit`, `StreamTrim`, `Consumer`, `StreamReadOptions`, `PendingRange`) | the §13 budget of four parameters per method |
| Command groups | `SortedSetCommands` (19 methods) and `HashCommands` (16) over the soft budget of 10 public methods | they mirror Redis's own command groups (ADR-002); a split would separate commands Redis documents together |
| Transactions | `transaction(Command ...)` over values, WATCH and UNWATCH | typed methods cannot return replies that do not exist until EXEC (ADR-016) |
| Error replies | the message names the kind; the text is in `$reply` | Redis repeats keys and arguments in some error replies, and messages reach logs (E-047) |
| Events | PSR-14 `CommandExecuted` and `CommandFailed` instead of the middleware pipeline | the tarball's middleware never saw a command (ADR-013) |
| Durations | `microtime(true)`, in milliseconds | `hrtime(true)` returns `int|float`, which Psalm level 1 refuses in arithmetic; a clock step during a command skews that one duration |
| Redis Cluster and Sentinel | Cluster withdrawn; Sentinel kept, through the SENTINEL command on each driver | the client's raw commands would need per-command key routing on a cluster, which Predis does not apply to raw commands and `RedisCluster` lacks for server commands; phpredis 6 changed the `RedisSentinel` constructor the tarball called, and the SENTINEL command is the same on both drivers (ADR-009) |
| phpredis minimum | 6.1 | the first release that builds on PHP 8.4 (its 6.1.0RC1 note: "fix PHP 8.4 compilation error") |
| Predis and psr/http-message | documented (SPEC-001 L-7), no `conflict` rule | Composer cannot make a conflict depend on Predis being installed; one on psr/http-message 1 would also block applications that use only phpredis |
| Code block | NS 6200–6399, already listed for kariricode/nosql; the tarball's sub-ranges kept, 6350–6369 unused | registry rule 4: a block keeps its owner |
| Toolchain | KaririCode Devkit 1.3.1; complexity, secret scan and SBOM from the devkit | the shared checks live in the devkit since 1.3.0 (ADR-011) |
| Psalm | `NoInterfaceProperties` suppressed; `PossiblyInvalidArgument` suppressed on `Redis::auth()` only | Psalm 6.19 does not model PHP 8.4 interface properties, and its callmap types `auth()` with phpredis 5's string argument; PHPStan and the suites check both (ADR-011) |
| PER-CS 3.1 | checked with `@PER-CS3.0` | PHP-CS-Fixer 3.95 implements 3.0 (E-046) |

## 8. Mutation Testing

Infection 0.35.10 with `infection.json5`: every default mutator on
`src`, the unit and integration suites, only the test cases that cover
each mutant, a 5 s time-out. Timed-out and errored mutants count as
detected. The three errored mutants change the step of the loops in
`Replies::pairs()` and `Replies::field()` to `$i = 2` or `$i -= 2`, which
then read outside the list until PHP stops; the timed-out one is the
same change to `Replies::field()`, which then never ends.

| Run | Since the previous run | Mutants | Escaped | MSI | Covered-code MSI |
|---|---|---|---|---|---|
| 1 | first measurement | 1104 | 29 | — | — |
| 2 | the escaped mutants killed by new tests or removed with simpler code | 1089 | 2 | — | — |
| 3 | the last two killed | 1088 | 0 | 100 % | 100 % |
| 4 | messages of 6260 name the error kind instead of the server's text; one mutant escaped, swapping the phpredis error text and the exception's message, because the driver tests compared messages | 1088 | 1 | 99.91 % | 99.91 % |
| 5 | the driver tests assert `$reply` | 1088 | 0 | 100 % | 100 % |

Run 5 is this record's.

## 9. Open Items

| # | Item | Closes when |
|---|---|---|
| 1 | G3: independent review for P0 findings | a second reviewer signs off |
| 2 | Closed 2026-12-06: kariricode/exception 2.0.3 lists NS 6200–6399 as claimed, with its codes; `composer.json` requires ^2.0.3, the lock holds 2.0.3, and `CodeBlockRegistryTest` requires the claim (the runs cited above used 2.0.2) | closed |
| 3 | Release v4.0.0 and the Packagist submission | the maintainer tags the release and submits it |
| 4 | The Document (MongoDB) and Search (Elasticsearch, OpenSearch) families | each is verified against its server (SPEC-001 L-1) |
| 5 | Redis Cluster, TLS and subscriptions | SPEC-001 L-2 to L-4 |
| 6 | End to end on Redis 7.4 or later and on Valkey | SPEC-001 L-8 |
