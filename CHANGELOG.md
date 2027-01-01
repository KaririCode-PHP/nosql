# Changelog

All notable changes to kariricode/nosql are documented here. The format
follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the
package uses [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- `KeyValueConnectionParams::$name`, for persistent connections: two that one process
  holds at the same time with the same server, database and user have a socket each when
  their names differ. Without names they can share one, and the second can end the
  `watch()` of the first (ADR-003).

### Changed

- A `username` without a password is refused when the parameters of a key-value
  connection or of its Sentinels are built (`InvalidOptionException`, NS_6370). Both
  drivers skipped the sign-in and worked as the default user of the server. For a user
  that Redis holds with `nopass`, give any password. 6.x accepted the pair: this is an
  exception to its promise, for security (ADR-003).
- `refresh()` throws `SearchRequestFailedException` (NS_6300) when a shard failed. It
  returned without an error (ADR-020).
- With a transport of the application, `CircuitOpenException` of
  kariricode/service-client becomes `ConnectionFailedException` (NS_6200),
  `UpstreamErrorException` the answer that it holds, and `ResponseException`
  `UnexpectedSearchReplyException` (NS_6307). All three became
  `InvalidSearchArgumentException` (NS_6306), as if the request were wrong (ADR-021).

### Fixed

- Predis 3.0.0 and 3.0.1 report a socket that is gone with a plain `RuntimeException`,
  which reached the application, also from `ping()`. It is `ConnectionLostException`
  (NS_6201) now.
- `scan()` of a pattern that matches no index gives no hits on OpenSearch, as on
  Elasticsearch, instead of `UnexpectedSearchReplyException`.

### Internal

- CI runs the integration suite of the key-value drivers against Redis 7.4. It was
  skipped there.

## [6.1.1] - 2026-12-30

### Changed

- The package declares KaririCode Specification 4.11.1. Its erratum concerns `kariricode/contract`
  only, so no rule changes here.

### Fixed

- `DocumentConnectionParams` could keep the process busy without an end while it read a host that
  names a port, when PHP runs with the tracing JIT and is older than 8.4.29 or 8.5.14. PHP lost
  what the pattern had found once it had compiled the method (php-src GH-25359). The JIT is off by
  default; `opcache.jit` set to `tracing`, `on` or a number such as `1255` turns the tracing JIT
  on. Releases 4.1.0 to 6.1.0 are affected. One host is enough, because the same host counts each
  time it is read: when measured, it began after 26 to 126 reads in one process. Hosts without a
  port are read right.

## [6.1.0] - 2026-12-29

`composer update kariricode/nosql` alone can leave 6.0.1 in place and report no error, without the
corrections below. This version needs `kariricode/exception` 3.0 and `kariricode/service-client` 6.0.
A requirement of an earlier version holds it back, in your own `composer.json` or in another package,
such as `kariricode/query-filter` 3.1.0. Update them together: `composer update "kariricode/*"`. Then
look at the version with `composer show kariricode/nosql`. If it is still 6.0.1,
`composer why kariricode/exception` shows which packages require 2.x. Until they accept 3.0, do what the
items below say for the time before the update.

### Security

- A persistent connection through phpredis (`persistent: true`) no longer takes
  over the database, the user or the watched keys of another connection. phpredis
  shares its persistent sockets by host and port, so a connection to database 0,
  or one without a password, could work in the database or as the user of the
  connection before it, and read, change or flush the wrong data. Releases 4.0.0 to
  6.0.1 are affected when one PHP process opens persistent connections to the same
  server with more than one database or user; Predis is not affected. Update. The
  connection now clears the socket with `RESET`, which needs Redis 6.2 or later, or
  Valkey: on an older server it fails with `ConnectionFailedException` (NS_6200),
  so turn `persistent` off there. Until you update, turn it off everywhere.
- Through phpredis, a transaction no longer runs without its `watch()` after the
  connection was lost. phpredis opened another connection by itself and told
  nobody, so `transaction()` could overwrite a key that somebody else had changed,
  or run its commands one by one. After a Sentinel failover, a long-running process
  also stayed on the old master. Releases 4.0.0 to 6.0.1 are affected; Predis is
  not. Update; until then, use `PredisConnection` where you call `watch()` or
  `transaction()`. A lost connection now throws `ConnectionLostException` (NS_6201), as
  it does through Predis, and the next command opens a new one. That includes a
  connection that the server closed while it was idle, for example by its `timeout`
  setting: in a worker that waits long between commands, call `ping()` before the
  first one, or catch the exception and repeat what is safe to repeat.
- A persistent connection through Predis, or through phpredis when its pools are off
  (`redis.pconnect.pooling_enabled`, on by default), no longer works on a socket that
  another request left half-way, for example at its time or memory limit. Before, the
  next request could write into a transaction that never ran (`set()` returned without
  an error and stored nothing) or, through Predis, get the reply to a command of the
  earlier one. Releases 4.0.0 to 6.0.1 are affected with a Predis before 3.9.0, and
  with phpredis without its pools. Update; until then, update Predis if you use it, or
  turn `persistent` off. Through Predis, a `watch()` of the earlier request can still
  stay behind with a Predis before 3.9.0 or a Redis before 6.2: the next
  `transaction()` may then throw `TransactionAbortedException` (NS_6263) once, and runs
  when you repeat it.
- Two persistent connections that one process holds at the same time, with the same
  server, database and user, still share one socket, and with it one `watch()`:
  through Predis from 3.1 on, and through phpredis when its pools are off. The second
  one can end the `watch()` of the first, whose `transaction()` then runs although the
  key has changed; through phpredis this now happens also when the second one only
  opens. Open one connection and share it, as the
  [guide](docs/how-to/key-value.md#connections-sentinel-and-health) says.
- The Search client refuses `%` in the names of indexes, aliases and templates,
  and in the patterns of reads, with `ArgumentException` (NS_6306). Before, a name
  that held one could stand for other indexes than the one it seemed to name, so
  `deleteIndex()` and `deleteByQuery()` could delete more than was asked for.
  Releases 4.2.0 to 6.0.1 are affected when part of a name comes from outside the
  application. Update; until then, let only lower-case letters, digits, `-`, `_`
  and `.` into such a name. An index of yours that has `%` in its name, or a name
  in date math, is reached through `request()`, with the name in the path encoded by
  `rawurlencode()`.
- `scan()` and `count()` of the Search client no longer give part of the result
  when a shard fails or has no copy that can answer. Before, a scan could end
  without some of the hits and a count could be too low, and nothing said so.
  Both now throw `SearchRequestFailedException` (NS_6300), as `search()` does.
  Releases 4.2.0 to 6.0.1 are affected. Update. A scan throws from the loop, after
  the hits of the earlier pages: when what you do with a hit is not safe to
  repeat, collect the hits first.
- Passwords and API keys stay out of stack traces when the store refuses a sign-in
  through phpredis, and when `SearchConnectionParams` refuses the credentials or a
  host that holds some. PHP writes arguments into a trace unless
  `zend.exception_ignore_args` is on, and it is off without a `php.ini`, as in the
  official Docker images. Releases 4.0.0 to 6.0.1 are affected for Redis, 4.2.0 to
  6.0.1 for Search. Update; where such a trace was logged or sent to an error
  tracker, change the password or the key.
- If you connect through Predis, update it to 3.9.0: earlier versions have the
  advisories GHSA-76pm-m236-89rf, GHSA-wq5p-q267-q2qv and GHSA-694h-p8j6-pw4j. The
  library accepts any Predis 3 and is now tested with 3.9.0.

### Fixed

- `transaction()` of the Redis client no longer stays open when a listener of its
  events throws before EXEC. Before, the next `set()` on that connection returned
  without an error and stored nothing, commands that return a value failed with
  `UnexpectedReplyException` (NS_6261), and every later `transaction()` failed too.
  Now nothing of that transaction runs, the exception of the listener reaches your
  code, and the connection can be used again. Releases 4.0.0 to 6.0.1 are affected,
  through both drivers, when a listener of `CommandExecuted` can throw. Update;
  until then, catch every exception inside your listeners.

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
- **`kariricode/service-client` ^6.0 is required.** With 5.x, the Search client could take an
  answer that stopped before its end, or whose headers or length were malformed, for a complete
  one. A read now goes to the next host, and
  fails with `ConnectionFailedException` (NS_6200) when none is left; a write ends in
  `ConnectionLostException` (NS_6201), because the cluster may have run it. Only an application
  that uses `kariricode/service-client` itself, for example to give `HttpSearchConnection` a
  `Transport` of its own, may have to change: see that package's
  [list of replacements](https://github.com/KaririCode-PHP/service-client/blob/main/docs/quality/STRICT-EXCEPTION-6-TARGET.md).
- For the development of this package only: it declares KaririCode Specification 4.11.0, its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md), and CI runs the gates with
  KaririCode DevKit 1.15.0, whose signature, commit and SHA-256 it checks first.

### Documentation

- Every public type has an example in its docblock, and the README one that runs
  without a server.
- The guides for Redis, MongoDB, search and events, the list of the exceptions and
  the upgrade from 5.x moved from the README to `docs/how-to/` and `docs/reference/`.
- The README opens with what the library is for, its use cases and the features
  of each family (Specification 4.11.0 §17.2, E-101). *Limits* now says that
  Redis has no TLS or subscriptions here and that Valkey has not been run, and
  *Errors* groups the codes by what to catch.
- `docs/README.md`, `SECURITY.md` and SPEC-001 §8 say that the exception of
  `CommandFailed` can carry keys and values in the server's text, as the README
  does.

## [6.0.1] - 2026-12-20

### Documentation

- Route private vulnerability reports to security@kariricode.org and clarify the
  support boundaries in `SECURITY.md`. No runtime changes.

## [6.0.0] - 2026-12-18

Conformance with KaririCode Specification 4.8.1: each failure has its own
final class, and the clients' speed is kept by instruction lanes. The
commands, their replies and the connections are unchanged.

### Changed

- **Breaking:** one final class per code (§8.4, E-073, E-074; ADR-022).
  The 16 exception classes of 5.x become 30, built by 140 named
  constructors, one per rule, that take no text from their callers. The
  seven classes that carried several codes become interfaces of the same
  names (`ArgumentException`, `CommandFailedException`,
  `ConfigurationException`, `ConnectionException`,
  `OperationTimedOutException`, `TransactionException`,
  `UnexpectedReplyException`), so a `catch` of them keeps working. The
  README's "Upgrading from 5.x" maps every 5.x named constructor.
- **Breaking:** an unexpected reply (6228, 6261, 6307) is a Runtime
  failure instead of a Protocol one (E-075): the server, a proxy or the
  library answered out of shape, not a request the caller malformed.
- **Breaking:** the shape a reply should have had is the enum `ReplyShape`
  (`$expected`), no longer text; a Search answer that lacks a field names
  it in `$field`. An error reply's kind is `$kind` on
  `KeyValueCommandFailedException`, MongoDB's error name `$codeName` on
  `DocumentCommandFailedException`.
- The rules that took text name themselves: the 24 of
  `InvalidCommandArgumentException`, the 19 of
  `InvalidDocumentArgumentException`, the 24 of
  `InvalidSearchArgumentException` and the 33 of `InvalidOptionException`.
- The Redis client checks a queued command's reply apart from a status
  reply (internal `Replies::queued()`).
- Declares KaririCode Specification 4.8.1; the toolchain is kcode 1.9.0.
- The lock moves to kariricode/contract 2.17.1, kariricode/exception 2.2.1
  and kariricode/service-client 5.1.0.

### Added

- Instruction lanes (§13.4, E-078; ADR-023): `nosql-keyvalue` serves 100
  requests of six commands each under a key prefix, `nosql-search` 100
  requests of a search of 20 hits, a GET and an index; both run in the
  `opcache` and `jit` modes against `tools/quality/devkit-instructions.json`
  with a tolerance of 1%, through `composer perf-cachegrind`.
- `tests/Conformance/ExceptionShapeTest.php` keeps the exceptions to §8.4
  on every run, `TestNamesTest.php` the test names to §19.8, and
  `tests/Unit/Exception/NamedConstructorsTest.php` checks the code, the
  family, the message and the data of every named constructor.

## [5.0.0] - 2026-12-17

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\NoSql\Connection\` | `KaririCode\NoSql\Core\Connection\` |
  | `KaririCode\NoSql\Document\` | `KaririCode\NoSql\Core\Document\` |
  | `KaririCode\NoSql\Driver\` | `KaririCode\NoSql\Core\Driver\` |
  | `KaririCode\NoSql\KeyValue\` | `KaririCode\NoSql\Core\KeyValue\` |
  | `KaririCode\NoSql\Search\` | `KaririCode\NoSql\Core\Search\` |

- The tests mirror the new folders.
- Requires kariricode/service-client ^5.0, which moved its folders the
  same way.
- The lock moves to kariricode/contract 2.16.1, kariricode/exception
  2.1.12 and kariricode/service-client 5.0.0.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [4.2.0] - 2026-12-16

The Search family (Elasticsearch, OpenSearch), verified against
Elasticsearch 9.6.0 and OpenSearch 3.10.1. With it the three families of
ADR-001 are released. Nothing of 4.1 is removed or renamed; the
Key-Value and Document families are unchanged.

### Added

- `Contract\Search\SearchClient` and `SearchConnection`, with
  `Search\RestSearchClient` over the REST APIs both servers share: index,
  create, get, exists, mget, update, delete, bulk, search, scan, count,
  deleteByQuery, createIndex, deleteIndex, indexExists, refresh,
  putMapping, mapping, updateAliases, resolveAlias, putIndexTemplate,
  deleteIndexTemplate and request (ADR-020). Searches refuse partial
  results; scans read through scroll and clear it when the loop ends,
  early or not; bulk requests report their failures by position.
- `Driver\Search\HttpSearchConnection` over a Transport of
  kariricode/service-client, its HttpTransport by default: reads (GET,
  HEAD, searches, counts, mget) pass to the next host when one does not
  answer, writes go to one host and are never sent twice, credentials
  travel only in the Authorization header and only over https to a
  machine other than this one (ADR-021).
- Values: `SearchConnectionParams` (hosts as base URLs and as
  service-client endpoints, Basic or API key credentials),
  `SearchRequest` (with `$safe` for a POST that only reads),
  `SearchResponse`, `WriteOptions`, `StoredDocument`, `SearchResult`,
  `SearchHit`, `SearchBulkAction`, `SearchBulkResult`, `AliasAction`;
  enums `Refresh` and `WriteResult`.
- Error codes 6300–6307 with `VersionConflictException` (Conflict),
  `SearchBulkFailedException`, `RejectedException` (ResourceExhausted,
  with the Retry-After seconds) and `IndexNotFoundException` (NotFound);
  `CommandFailedException` gains `$errorType`, and `ConnectionException`,
  `OperationTimedOutException`, `ArgumentException` and
  `UnexpectedReplyException` gain the Search cases.
  `ConfigurationException::invalidOption()` and
  `UnexpectedReplyException::forSearch()` take the previous exception.
- `ConnectionRegistry::search()`.
- ADR-020 and ADR-021; ADR-004 is resolved without a builder.

### Changed

- Requires `kariricode/service-client` ^4.2, the HTTP transport of the
  Search family; the package requires no HTTP library from outside the
  ecosystem.
- CI starts Elasticsearch 9.6.0 and OpenSearch 3.10.1 (the official
  archives, checked against their SHA-512) on 127.0.0.1, one node each,
  for the Search suite.
- SPEC-001 describes 4.2.0; its sections from Connections and the
  Registry on move one number down, after the new Search Family (§5).

### Fixed

Against the Search family of the 4.0.0 tarball, never released:

- A bulk accumulator that counted two lines for every delete action, so
  its thresholds flushed at the wrong sizes.
- Wrappers around elasticsearch-php and opensearch-php that never ran
  against a server; elasticsearch-php refuses to talk to OpenSearch.

## [4.1.0] - 2026-12-16

The Document family (MongoDB), verified against MongoDB 9.0.9 as a
replica set. Nothing of 4.0 is removed or renamed; the Key-Value family
is unchanged.

### Added

- `Contract\Document\DocumentClient` and `DocumentConnection`, with
  `Document\MongoDocumentClient` over the official library
  (mongodb/mongodb 2.5 or later on ext-mongodb 2.5 or later): insertOne,
  insertMany, updateOne, updateMany, replaceOne, deleteOne, deleteMany,
  bulkWrite, findOne, find, countDocuments, estimatedDocumentCount,
  distinct, aggregate (arrays or `MongoDB\Builder\Pipeline`),
  findOneAndUpdate, findOneAndReplace, findOneAndDelete, createIndex,
  dropIndex, listIndexes, createCollection, dropCollection,
  listCollectionNames, runCommand and transaction (ADR-017).
- `Driver\Document\MongoDbConnection` and
  `ValueObject\DocumentConnectionParams`: hosts of a replica set or one
  `mongodb+srv` host, credentials as driver options, TLS with a CA file,
  timeouts, read preference and read concern; `ValueObject\WriteConcern`
  with majority writes within 10 seconds by default and `w: 0` refused
  (ADR-018).
- `transaction()` runs a callback in a session through
  `MongoDB\with_transaction()`, so transient errors run it again and an
  unknown commit is sent again (ADR-019).
- `Document\GridFsBucket`: upload, download, delete, rename and find
  (ADR-010).
- Options and results as values: `FindOptions`, `AggregateOptions`,
  `FindAndModifyOptions`, `IndexOptions`, `BulkOperation`,
  `UpdateResult`, `BulkWriteResult`; enums `ReadPreference`,
  `ReadConcern`, `ReturnDocument`.
- Error codes 6220–6228 with `DuplicateKeyException` (Conflict),
  `WriteConcernException`, `BulkWriteFailedException`,
  `OperationTimedOutException` (DeadlineExceeded) and
  `FileNotFoundException` (NotFound); `CommandFailedException` gains
  `$serverCode`, and `ConnectionException`, `TransactionException`,
  `ArgumentException` and `UnexpectedReplyException` gain the Document
  cases.
- `ConnectionRegistry::document()`.
- ADR-017, ADR-018 and ADR-019; ADR-007 and ADR-010 are accepted.

### Changed

- Requires `kariricode/contract` ^2.14.1 and `kariricode/exception`
  ^2.1.4, for the Conflict and DeadlineExceeded families of the new
  exceptions.
- ext-mongodb and mongodb/mongodb are suggested; mongodb/mongodb joins
  predis/predis in `require-dev`.
- CI starts MongoDB 9.0.9 (the official archive, checked against its
  SHA-256) as a one-node replica set with test commands on, for the
  Document suite; `composer mutation` runs one mutant at a time, as the
  suite's fail points are global to the server.
- SPEC-001 describes 4.1.0; CONTRIBUTING.md and SECURITY.md cite the
  KaririCode Specification 4.6.0 and kcode 1.8.0.

### Fixed

Against the Document family of the 4.0.0 tarball, never released:

- A write concern enum that sent `"journal"` and `"0"` as `w` values,
  which MongoDB refuses as unknown tag sets.
- `findOne()` declared an array while its type map returned objects.
- Messages that interpolated document and file ids.

## [4.0.1] - 2026-12-16

Declares KaririCode Specification 4.6.0. Nothing in the public API is
added, removed or renamed.

### Changed

- `composer.json` declares KaririCode Specification 4.6.0
  (`extra.kariricode.spec`), and `docs/quality/QD-V460-COMPLIANCE.md`
  records the gates it asks for.
- Every public type carries one tier of Specification §32.3 (`@api` or
  `@internal`); the README gains the Compatibility and Limits sections.
- The PHP examples of the README run in CI (`kcode docs:examples:run`).
- CI runs KaririCode Devkit 1.8.0 with the Specification 4.6 gates
  (`spec:check`, `perf:audit`), installs kcode with a verified checksum
  and pins every action by commit SHA.
- The README follows the KaririCode layout, with one license line.

### Security

- The lock moves to Predis 3.8.1, which fixes GHSA-wv76-v8xg-gx83
  (quadratic RESP3 set parsing); applications that use `PredisConnection`
  should install Predis 3.8.1 or later. The constraint `^3.0` is
  unchanged.

## [4.0.0] - 2026-12-06

The first tagged release. Nothing was tagged or published on Packagist
before, and the repository had no commits; the earlier code exists in
one component tarball, 4.0.0 (2026-03-08), which this release keeps the
number of. The tarball had three families (Key-Value, Document,
Search), 77 source files and one test file; this release brings the
shared core and the Key-Value family to Spec V4.3.3, verified end to end
against Redis 7 with phpredis and Predis, and leaves the Document and
Search families for later releases, each once it can be verified against
its server (ADR-001). The notes below compare with the tarball, for
anyone who used it; every fix was reproduced on the tarball's code
first, against Redis 7.0.15.

### Spec V4.3.3 conformance (2026-12-06)

**Breaking** (against the 4.0.0 tarball)

- Requires `kariricode/contract` ^2.12 (the tarball required ^4.0, which
  does not exist), `kariricode/exception` ^2.0.3 and
  `psr/event-dispatcher` ^1.0; ext-redis and predis/predis ^3.0 are
  suggested.
- The Document family (MongoDB: clients, collections, cursors, change
  streams, GridFS, the aggregation builder) and the Search family
  (Elasticsearch, OpenSearch: clients, indexes, templates, aliases, the
  bulk accumulator, scroll, the DSL builder) are not in this release
  (ADR-001, ADR-004, ADR-007, ADR-010).
- One client, `KeyValue\RedisKeyValueClient`, over a
  `Contract\KeyValue\RedisConnection` (`Driver\KeyValue\PhpRedisConnection`
  or `PredisConnection`), replaces `PhpRedisKeyValueClient`,
  `PredisKeyValueClient` and the drivers' `getRedis()`/`getClient()`
  (ADR-003, ADR-012).
- `KeyValueClient` joins narrow command interfaces (`KeyCommands`,
  `StringCommands`, `HashCommands`, `ListCommands`, `SetCommands`,
  `SortedSetCommands`, `StreamCommands`, `ScriptCommands`,
  `ServerCommands`).
- Values, fields and members are strings, no longer `mixed` encoded by
  phpredis's serializer; the serializers, `RedisSerializer` and the
  `serializer` parameter are withdrawn (ADR-014).
- The key prefix is a client argument, `new RedisKeyValueClient($connection,
  prefix: 'app:')`, no longer a connection parameter (ADR-015).
- Typed results: `set()`, `mset()`, `lSet()`, `lTrim()`, `flushDb()`,
  `watch()` and `unwatch()` return nothing; `hMSet()` returns the fields
  added; `sPop()` and `sRandMember()` return lists; `zRange()` and
  `zRevRange()` lose `$withScores` for `zRangeWithScores()` and
  `zRevRangeWithScores()`; `zAdd()` takes `member => score`;
  `mget()`, `hMGet()` return null for a missing value.
- Options are values: `lInsert()` takes `ListPosition`;
  `zRangeByScore()` and `zRevRangeByScore()` a `Limit`; `xAdd()` and
  `xTrim()` a `StreamTrim`; `xReadGroup()` and `xClaim()` a `Consumer`;
  `xReadGroup()` `StreamReadOptions`; `xPending()` a `PendingRange`
  (and returns `PendingEntry` values); `xInfo()` returns `StreamInfo`;
  `zUnionStore()`/`zInterStore()` take `Aggregate`.
- The SCAN family returns generators (`scan(string $pattern, int $count)`)
  instead of taking the cursor by reference.
- `multi()` and `Pipeline` are replaced by `transaction(Command ...)`
  (ADR-016); `subscribe()` and `pSubscribe()` are withdrawn (PUBLISH
  stays).
- `NoSqlConnectionManager` is replaced by the immutable
  `Connection\ConnectionRegistry` (`keyValue()`, `healthCheck()`,
  `disconnectAll()`).
- Exceptions are built on kariricode/exception with codes `[NS_6200]` to
  `[NS_6373]`: `NoSqlException` is the marker interface;
  `ConnectionException`, `CommandFailedException`,
  `TransactionException`, `UnexpectedReplyException`,
  `ArgumentException`, `ConfigurationException`,
  `ConnectionNotFoundException`. `DocumentException`,
  `KeyValueException`, `SearchException` and
  `SerializationException` are withdrawn (ADR-006).
- `KeyValueConnectionParams` keeps host, port, database, password,
  timeout, read timeout, persistence and Sentinel, adds `username`
  (ACL), and drops `prefix`, `serializer`, `retryInterval`,
  `maxRetries`, `cluster` and `nodes`. Redis Cluster is not offered
  (ADR-009).
- The middleware pipeline (Logging, Profiling, Prefix, Retry,
  CircuitBreaker), the bridges (Cache, DataFlow, Observability), the
  events of the tarball, `DataStoreEvent`, `NoSqlDriver`,
  `NoSqlDriverType`, `ReadPreference`, `WriteConcern`, the result values
  of the Document and Search families and `RedisStreamHelper` are
  withdrawn (ADR-005, ADR-008, ADR-013).

**Fixed**

- phpredis error replies became `false` and were cast: `incr()` on a
  string returned 0; every error reply now throws
  `CommandFailedException` (6260) on both drivers.
- With a prefix, Predis sent the stream reads, acknowledgements and
  group commands as raw commands its prefix option skips, so
  `xLen('orders')` saw an entry and `xRange('orders')` none; the client
  prefixes every key itself.
- `set($key, $value, 0)` (and any TTL below 1) stored the value with no
  expiry; it now fails with `ArgumentException` (6264).
- `lInsert($key, 'before', …)` inserted after the pivot on phpredis,
  which took anything but `'BEFORE'` as after.
- Sentinel discovery called `new RedisSentinel($host, $port, $timeout)`,
  which phpredis 6 rejects (it takes an options array); the
  ArgumentCountError was swallowed and the connection failed with "No
  Sentinel could resolve master" against a healthy Sentinel.
- `RedisStreamHelper::ensureGroupExists()` swallowed every exception,
  connection failures included; `xGroupCreate()` returns false for
  `BUSYGROUP` only and throws the rest.
- A transaction aborted by WATCH (sent through the native client; the
  tarball had no `watch()`) returned an empty list on both drivers, as
  an empty transaction would, and a command failing inside EXEC went
  unnoticed (`false` or an error object in the list); both now throw
  `TransactionException` (6263, 6262). Commands queued after `multi()`
  cast the queued reply to their return type, with a PHP warning for the
  integer ones; transactions now take `Command` values.
- The middleware never saw a command: its contract exposed only
  `getName()`; logging, profiling, retries and the circuit breaker did
  nothing, and the observability bridge recorded nothing.
- `PhpRedisDriver::isConnected()` sent a PING on every call; it reads the
  socket state.

**Security**

- The key prefix applies to every key, Lua KEYS entry and channel on
  both drivers, and DBSIZE and FLUSHDB are refused under a prefix, so a
  tenant's client cannot reach, count or erase other tenants' keys
  (OWASP ASVS 5.0 V8.4.1).
- Passwords are `#[\SensitiveParameter]` and masked in debug output;
  exception messages carry endpoints, commands and sizes, never values,
  keys or credentials. An error reply is named by its kind
  (`WRONGTYPE`); the server's text, which can repeat keys and arguments,
  is kept in `CommandFailedException::$reply` (Spec V4.3.3 E-047,
  V16.2.5).
- `PhpSerializer` and its `unserialize()` are gone with the serializers.
- Persistent sockets are keyed by database and user (phpredis
  `persistent_id`, Predis `persistent`), so a pooled socket is never
  handed to a connection for another database or user; the tarball keyed
  them by host and port only and skipped SELECT for database 0.

**Added**

- `KeyValue\Command`, `KeyValue\Key`, `KeyValueClient::execute()` (any
  command under the prefix), `watch()`, `unwatch()`, `setNx()` with an
  expiry, `getDel()`, `hExpire()`, `hTtl()`.
- `Event\CommandExecuted` and `Event\CommandFailed` through an optional
  PSR-14 dispatcher (ADR-013).
- `ValueObject\Limit`, `StreamTrim`, `Consumer`, `StreamReadOptions`,
  `PendingRange`, `PendingEntry`, `StreamInfo`; `Enum\ListPosition`,
  `Enum\Aggregate`.
- Quality gates through KaririCode Devkit 1.3.1 (ADR-011): PHPStan max
  on `src` and `tests`, Psalm level 1, PER-CS, complexity budgets,
  unit, integration and conformance suites, mutation testing, security
  and SBOM; CI on PHP 8.4 and 8.5 with ext-redis.
- ADR-001 to ADR-016 (the tarball's ten rewritten, six new); SPEC-001
  rewritten; README, SECURITY.md, CONTRIBUTING.md and the QD-V433
  quality record. The tarball's gap analyses and its competitive
  analysis were not carried over: their claims described the unverified
  families.

### The 4.0.0 tarball (2026-03-08), never released

Three families (Document over mongodb/mongodb, Key-Value over phpredis
and Predis, Search over elasticsearch-php and opensearch-php), a shared
middleware pipeline, semantic exceptions in 6200–6399, connection
events, health checks, Redis Streams, Cluster and Sentinel detection,
Elasticsearch templates, aliases and a bulk accumulator, MongoDB GridFS
and an aggregation builder.
