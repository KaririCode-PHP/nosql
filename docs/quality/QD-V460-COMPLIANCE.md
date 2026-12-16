# QD-V460-COMPLIANCE: kariricode/nosql

Quality record against KaririCode Specification 4.6.0 (§29.4), written from
measured runs: the CI run of `main` at `b62c1d87f38963992539c7d9aa04de0cab1f96aa`
(2026-12-16), [run 49899089701](https://github.com/KaririCode-PHP/nosql/actions/runs/49899089701), on PHP 8.4.28 with KaririCode Devkit
1.8.0 (`kcode.phar`, SHA-256
`ceb1ad0875cf3ddeea85d073d5339d8b768903a0b3b40a8b9b3ce059338d025d`), the
tools locked in `devkit.lock`, ext-mongodb 2.5.10 and MongoDB 9.0.9 (the
official archive, SHA-256
`4014a778b3d8a9cbfa10d442309e81fc595abd924ddeb65e55a7e7b0db4ede59`) as a
one-node replica set with test commands on. The component version is
4.1.0, released from this revision with this record.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.6.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 96 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 497 methods within the §13 budgets of the Specification 4.6.0; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 68 file(s) in 79 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Tests | `composer test` | every suite passes; failOn* set | 686 tests, 7614 assertions, the Document suite against MongoDB 9.0.9 | pass |
| Lowest dependencies | `composer update --prefer-lowest`, `composer test` on PHP 8.5.13 | every suite passes | 686 tests, 7614 assertions on mongodb/mongodb 2.5.0, kariricode/contract 2.14.1, kariricode/exception 2.1.4, psr/log 1.1.4 | pass |
| Mutation | `composer mutation` (one mutant at a time) | MSI and covered MSI ≥ 80% | 1668 mutants: 1659 killed, 3 errors and 1 time-out (detected), 5 escaped (equivalent, below); covered-code MSI 99%, mutation code coverage 100% | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory in either lock, secret-scan: 0 finding(s), self-test ok | pass |
| Specification | `kcode spec:check` | 0 failed | passed (7 passed, 1 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 12 examples: 0 passed, 0 failed, 12 illustrative not run. | pass |
| SBOM | `composer sbom` | CycloneDX 1.5 written | 118 component(s), 224 dependency edge(s), 0 unresolved requirement(s) | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is
empty. `psalm.xml` suppresses `NoInterfaceProperties` (see the file). The
warning of `spec:check` says that `.php-cs-fixer.dist.php` enables
`@PER-CS3.0`, which the specification accepts in place of `@PER-CS3x0`. The
examples need a Redis server or a MongoDB replica set, so they are marked
illustrative; the integration suites run the same calls against the servers.

## The Document family against MongoDB 9.0.9

The suite drives the server itself, with no double of the library; the
`failCommand` fail point makes it fail a command on demand. Measured in the
run above and locally on the same versions:

| Behaviour | Test |
|---|---|
| Every operation, its options and its counts | `MongoDocumentClientTest` |
| Every operation inside a transaction, invisible outside until the commit | `TransactionTest::everyOperationOfTheBoundClientRunsInTheTransaction` |
| A transient error runs the work again; an unknown commit is sent again; a refused commit is 6220 | `TransactionTest` (fail points with the TransientTransactionError and UnknownTransactionCommitResult labels) |
| The session ends with `transaction()`, committed or aborted | `TransactionTest::theBoundClientRefusesWorkOnceTheTransactionHasEnded` |
| A duplicate key (6221), a write concern the replica set cannot meet (6222), refusals in a bulk write (6223), a time limit (6224) | `MongoDocumentClientTest` |
| A server that does not answer (6200), refused credentials (6200), a socket closed during an operation (6201) | `MongoDbConnectionTest` |
| Options reach the server only when set | `MongoDocumentClientTest::aggregationOptionsReachTheServerOnlyWhenSet` (the driver's command monitor) |
| GridFS: chunks, rename, delete, a missing id (6227) | `GridFsBucketTest` |

## Equivalent mutants

| Mutant | Why no test can kill it |
|---|---|
| `Failures.php:150`, `&&` to `\|\|` in the name of the server's error | Every reply of the server carries `codeName` as a string; the driver's `CommandException` cannot be built with a reply outside the driver |
| `MongoDocumentClient.php:380`, the `throw` of an empty result removed | Unreachable: `with_transaction()` either runs the work, which stores its result, or throws |
| `MongoDbConnection.php:65`, `ping: 1` to 0 and to 2 (two mutants) | The server answers a ping whatever its value |
| `MongoDbConnection.php:125`, `\|\|` to `&&` in the check for the extension | The suites run with ext-mongodb loaded; the check guards a deployment without it |

The 3 errors and the time-out are detected mutants: they break the suite
(the time-out is an endless loop in `KeyValue\Replies`).

## Reproduction

CI repeats every row above on each push to `main` ([run 49899089701](https://github.com/KaririCode-PHP/nosql/actions/runs/49899089701));
CONTRIBUTING.md shows how to start the replica set by hand.

## Not automated

Open, not scored (E-006):

- G2: the content criteria C1–C5 of the documentation, beyond the examples
  that run.
- G3: a manual review for P0 issues.
- The coverage floors of §19.5: CI does not publish a coverage report.

## Open items

| Item | Owner |
|---|---|
| Signed tag for the release (§32.2) | author |
