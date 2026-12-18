# QD-V480-COMPLIANCE: kariricode/nosql

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of `main` at `8594985778e537df7ac6049c68daa3cbaa1390b4`
(2026-12-18), [run 50255434282](https://github.com/KaririCode-PHP/nosql/actions/runs/50255434282), on PHP 8.4.29 with
KaririCode Devkit 1.9.0 (`kcode.phar`, SHA-256
`a60e91f4e53086d371afae19967cfca9de83092665de304c2cfe7f8d24176d4b`) and the
tools locked in `devkit.lock`. The component version is 6.0.0, released from this revision.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

The suites run against ext-mongodb 2.5.10 and MongoDB 9.0.9 (the official
archive, SHA-256
`4014a778b3d8a9cbfa10d442309e81fc595abd924ddeb65e55a7e7b0db4ede59`) as a
one-node replica set with test commands on, Elasticsearch 9.6.0 (SHA-512
`7a8f2dc3e808ec3846da9cec21a5ddcba8cbac570d5180e35efe1dc990eef2399be25edebb21362524ad40b0cf8fdc7a956dffe95c99901dd15f4df1a54e255e`)
and the minimal distribution of OpenSearch 3.10.1 (SHA-512
`c9d0864196d1f88f13c9aa57629ee01da3c5f5204d6fde6ba6028ca5b1846fa3bbe9c8c671836bec6d73e0d1080454cb72383e3f8106156e5da5bf7578175105`),
one node each on 127.0.0.1, as `.github/workflows/ci.yml` starts them.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 160 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 766 methods within the §13 budgets of the Specification 4.8.0; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 116 file(s) in 171 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `composer perf-cachegrind` | every lane within 1% of the baseline (§13.4) | nosql-keyvalue 9,890,418 (opcache) and 7,521,130 (jit), nosql-search 66,173,706 (opcache) and 58,047,529 (jit) instructions per steady pass, PHP 8.4.28, with `opcache.file_update_protection=0`; a pass serves 100 requests of six commands under a key prefix, and 100 requests of a search of 20 hits, a GET and an index (local run; ADR-023) | pass |
| Tests | `composer test` | every suite passes; failOn* set | 990 tests, 15002 assertions; the Document suite against MongoDB 9.0.9, the Search suite against Elasticsearch 9.6.0 and OpenSearch 3.10.1 | pass |
| Lowest dependencies | `composer update --prefer-lowest`, `composer test` on PHP 8.5.14 | every suite passes | 990 tests, 14990 assertions on mongodb/mongodb 2.5.0, kariricode/contract 2.14.1, kariricode/exception 2.1.4, kariricode/service-client 5.0.0, psr/log 1.1.4 | pass |
| Mutation | `composer mutation` (one mutant at a time) | MSI and covered MSI ≥ 80% | 2837 mutants: 2827 killed, 3 errors, 1 syntax error and 1 time-out (detected), 5 escaped (equivalent, below); covered-code MSI 99%, mutation code coverage 100%; 7 min 34 s | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (7 passed, 1 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 17 examples: 0 passed, 0 failed, 17 illustrative not run. | pass |
| SBOM | `composer sbom` | CycloneDX 1.5 written | 119 component(s) (4 runtime, 6 development, 114 toolchain), 227 dependency edge(s), 0 unresolved requirement(s) | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is
empty. `psalm.xml` suppresses `NoInterfaceProperties` (see the file). The
warning of `spec:check` says that `.php-cs-fixer.dist.php` enables
`@PER-CS3.0`, which the specification accepts in place of `@PER-CS3x0`. The
examples need a Redis server, a MongoDB replica set or a search cluster, so
they are marked illustrative; the integration suites run the same calls
against the servers.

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

## The Search family against Elasticsearch 9.6.0 and OpenSearch 3.10.1

One suite (`SearchTestCase`) runs against both servers through
kariricode/service-client's HttpTransport, each test on indexes of its own,
deleted by name afterwards. Measured in the run above and locally on the
same versions:

| Behaviour | Test |
|---|---|
| Documents, ids that need encoding, versions, sequence numbers | `aDocumentGoesInAndComesBackWithItsVersion`, `idsThatNeedEncodingReachTheirDocument` |
| A missing index (6305), an id that exists on create (6301), a stale conditional write (6301) | `aMissingIndexIsReportedAsSuch`, `createRefusesAnIdThatExists`, `aConditionalWriteFailsWhenTheDocumentChanged` |
| Update results (Updated, Noop, NotFound, Created by the upsert); deletes; mget in order | `anUpdateMergesItsChangesAndSaysWhatItDid`, `aDeleteSaysWhetherTheDocumentWasThere`, `mgetAnswersEveryIdInOrder` |
| Bulk requests: every kind counted; failures by position with what took effect (6302) | `aBulkRequestRunsEveryKindAndCountsThem`, `failedActionsOfABulkRequestAreReportedByPosition` |
| Searches: totals, scores, highlight, aggregations, `search_after`; a query the parser refuses (6300 with its status and type) | `aSearchReturnsHitsTotalsScoresAndAggregations`, `sortedPagesFollowEachOtherWithSearchAfter`, `aQueryTheServerCannotParseCarriesItsStatusAndType` |
| Scans read every page and leave no scroll open on the nodes, after a `break` too | `aScanReadsEveryPageAndFreesItsScroll` |
| Indexes, mappings, aliases moved together, index templates; no pattern reaches `deleteIndex()` | `indexesAreCreatedMappedAndDeleted`, `aliasesMoveAtOnceAndResolve`, `anIndexTemplateShapesTheIndexesItMatches`, `aPatternNeverDeletesIndexes` |
| A host that does not answer: connect fails (6200), reads pass to the next host, a write does not (6201) | `aHostThatDoesNotAnswerFailsOrPassesTheReadOn` |

## Equivalent mutants

| Mutant | Why no test can kill it |
|---|---|
| `Failures.php:150`, `&&` to `\|\|` in the name of the server's error | Every reply of the server carries `codeName` as a string; the driver's `CommandException` cannot be built with a reply outside the driver |
| `MongoDocumentClient.php:381`, the `throw` of an empty result removed | Unreachable: `with_transaction()` either runs the work, which stores its result, or throws |
| `MongoDbConnection.php:67`, `ping: 1` to 0 and to 2 (two mutants) | The server answers a ping whatever its value |
| `MongoDbConnection.php:127`, `\|\|` to `&&` in the check for the extension | The suites run with ext-mongodb loaded; the check guards a deployment without it |

The 3 errors, the syntax error and the time-out are detected mutants: they
break the suite, or PHP refuses to load them (the time-out is an endless loop
in `KeyValue\Replies`). The run lists the escaped mutants by count only
(`--show-mutations=0`); they are the five of this table, whose code 6.0.0
did not change.

## Reproduction

CI repeats every row above on each push to `main` and on each pull request,
except the instruction counts, which need Valgrind and the PHP build of the
baseline: `composer perf-cachegrind` repeats them locally (ADR-023).
CONTRIBUTING.md shows how to start the replica set and the search servers by
hand.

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
