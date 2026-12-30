# Security Policy — kariricode/nosql

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0
level 2 (`extra.kariricode.asvs` in `composer.json`), KaririCode
Specification 4.11.1 §12, §20–§24 and §32.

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

The maintainer records a private tracking identifier, the affected versions,
the severity and exploitability, the owner, and the remediation deadline.
The Specification §24.6 handling process remains in force: acknowledge a
report within seven calendar days and triage within fourteen, with exposed
credentials and exploited vulnerabilities handled first.

| Confirmed risk | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; remediate within 7 calendar days |
| High | Remediate within 30 calendar days |
| Medium | Remediate within 90 calendar days |
| Low | Remediate within 180 calendar days |

These deadlines depend on the risk and are not a service-level guarantee; an
earlier deadline imposed by the incident, a stricter policy, or law takes priority.
The owner may explicitly approve a time-limited exception with documented
scope, rationale, compensating mitigation and expiry. Review the exception
before expiry; it never converts failed or incomplete mandatory release
controls into a pass. Validate the fixed revision through all applicable
quality and security gates and coordinate disclosure under §24.6.

## Supported Versions

| Version | Status |
|---|---|
| 6.x | Supported |
| < 6.0 | Not supported |
| The 4.0.0 tarball | Not supported; it turned error replies into values, left streams unprefixed on Predis, stored values with a TTL of 0 for ever and swallowed connection failures (see CHANGELOG, Fixed) |

## Threat Model

The package carries an application's commands to a Redis-protocol store,
a MongoDB deployment or an Elasticsearch or OpenSearch cluster, and
their replies back. The application, its configuration, its Lua
scripts, its server-side JavaScript and its Painless scripts are
trusted; the values and documents it writes, and the values it puts in
filters and queries, may come from users; the store answers what it
holds. The threats are a value read as a command, an operator, a path
or query syntax, one tenant's client reaching another tenant's keys, a
failure taken for a value (a wrong balance, a lost job, a write that
was not acknowledged, a search that dropped a shard's hits), a pattern
deleting indexes, credentials leaking into logs or URLs, a request held
by a deployment that does not answer, and traffic read on the
network.

```
application ─► RedisKeyValueClient ─► Command (keys marked) ─► prefix + encode ─► RedisConnection ─► phpredis / Predis ─► store
            ◄─ typed value or coded exception ◄─ Replies (decode or refuse) ◄─ normalised reply ◄─────────────────────────┘
                                   └─► PSR-14 events: command name and duration; a failure adds its exception

application ─► MongoDocumentClient ─► names checked ─► mongodb/mongodb (BSON documents) ─► ext-mongodb ─► MongoDB
            ◄─ arrays, result values or coded exception ◄─ Failures (one mapping) ◄─ driver exceptions ◄─┘
                                   └─► PSR-14 events: operation name and duration; a failure adds its exception

application ─► RestSearchClient ─► names, ids checked; JSON bodies ─► HttpSearchConnection (Authorization header) ─► service-client HttpTransport ─► cluster
            ◄─ arrays, result values or coded exception ◄─ Failures (one mapping) ◄─ status and body ◄────────────────────────────────────────────┘
                                   └─► PSR-14 events: operation name and duration; a failure adds its exception
```

| Threat | Control in this package | Residual risk | ASVS 5.0 |
|---|---|---|---|
| A value read as a command | every argument is a length-prefixed bulk string; values are never joined into command text | — | V1.2.4 |
| Script injection | keys and arguments reach scripts as KEYS and ARGV; the documentation requires script sources from the application | a script built from input runs with full access to the database | V1.3.2 |
| One tenant's client reaching another's keys | the client prefixes every key, Lua KEYS entry and channel on both drivers; SCAN matches the prefix literally; DBSIZE and FLUSHDB are refused under a prefix | a Lua script can name keys outside the prefix in its body | V8.4.1 |
| A failure taken for a value | error replies throw `CommandFailedException`; replies of another shape throw `UnexpectedReplyException`; aborted and partly failed transactions throw; invalid arguments fail before sending | — | V16.5.3 |
| A lost connection hiding a write | a broken connection throws 6201, saying the command may or may not have run; nothing is retried automatically | the caller decides whether the command can run again | V16.5.3 |
| Credentials and values in logs and dumps | passwords are `#[\SensitiveParameter]`, also where the connection passes them on, so they stay out of stack traces, and masked in `__debugInfo()`; messages name endpoints, commands, sizes and the kind of an error reply, never the server's text, which can repeat keys and arguments; events name the command, never its keys or values | the driver's own exception, the previous one, holds its message, and with Predis also the connection with its password: log messages, never a dump of an exception; `CommandFailedException::$reply` holds the server's text; the `CommandFailed` event carries that exception | V16.2.5 |
| A pooled socket reused for another database or user | Predis keys its persistent sockets by database and user; phpredis pools them by host and port, so the connection sends RESET before it uses one: database 0, the default user, no MULTI or WATCH left. A server that refuses RESET fails the connection (6200) | persistent connections through phpredis need Redis 6.2 or later; code of yours that calls `pconnect()` with the same host and port shares the pool and finds the socket as this package left it; from Predis 3.1 on, and through phpredis with `redis.pconnect.pooling_enabled=0`, two persistent connections of one process with the same server, database and user share one socket, `watch()` included: open one and share it, or turn `persistent` off where keys are watched | V8.4.1 |
| What a request that ended half-way left on a persistent socket | an open transaction or an unread reply never reaches the next request: RESET clears the socket for phpredis; `PredisConnection` asks for an ECHO when it opens and replaces a socket that answers something else | with a Predis before 3.9.0 or a Redis before 6.2, the keys that request watched stay watched through Predis, so the next transaction can throw 6263 once | V16.5.3 |
| Traffic read on the network (Redis) | — | TLS (`rediss://`) is not offered: keep the store on a private network or behind a TLS tunnel | V12.3.1 |
| An operator in a MongoDB filter | filters, updates and pipelines are BSON documents, never query text; collection, field, bucket, index and command names are checked before sending | an array from input that reaches a filter can carry an operator (`['$ne' => '']`): cast input to the type it should have | V1.2.4 |
| Server-side JavaScript | the package sends none of its own | `$where`, `$function` and `$accumulator` run whatever code reaches them: build them from constants, or run the server with JavaScript off | V1.3.2 |
| A MongoDB failure taken for a value | duplicate keys (6221), write concerns not met (6222), refusals in a bulk write (6223, with what took effect), time limits (6224) and unconfirmed commits (6225) throw; `w: 0` is refused when the parameters are built | a write concern error comes after the write took effect: read before writing again | V16.5.3 |
| MongoDB credentials in messages and logs | credentials reach the driver as options, never in the connection string, which is the only endpoint messages carry; the password is `#[\SensitiveParameter]` and masked in `__debugInfo()`; events name the operation only | the driver's exception, the previous one, can name hosts | V16.2.5 |
| Traffic read on the network (MongoDB) | TLS with a CA file; no option turns certificate or host name checks off | TLS is off by default: turn it on outside a private network | V12.3.1 |
| A request held by a deployment that does not answer | 5 seconds to select a server, 10 to connect, 30 for a socket; majority writes wait 10 seconds at most | — | — |
| A transaction's work run twice | the work is retried only on MongoDB's TransientTransactionError label, as the drivers' specification asks | side effects outside the database inside the work run again: put them after `transaction()` | — |
| A value read as a path or as query syntax (Search) | names are checked, and the characters of a path, `%` among them, are refused; ids are checked and percent-encoded; bodies are JSON written by `json_encode()`; the documentation puts input in `match`, `multi_match` or `simple_query_string` | `query_string` parses its text as Lucene syntax and `script` runs Painless: built from input, they reach other fields or run code | V1.2.4, V1.3.2 |
| A pattern deleting indexes | every API that acts on one index, alias or template takes one exact name; `deleteIndex('logs-*')` is refused before sending (OpenSearch would delete every match) | `request()` sends whatever path the application gives it | — |
| A search failure taken for a value | error answers throw coded exceptions; a search, each page of a scan and a count refuse partial results; `timed_out` throws 6303; a version conflict throws 6301; bulk failures come by position with what took effect (6302); a 429 throws 6304 with Retry-After | — | V16.5.3 |
| A lost answer hiding a search write | a write that gets no answer throws 6201 and is never sent to another host | the caller decides whether the write can run again | V16.5.3 |
| Search credentials in URLs, messages and logs | credentials go in the Authorization header only; hosts with credentials in them are refused; the hosts, the password and the key are `#[\SensitiveParameter]`, so they stay out of stack traces, and the last two are masked in dumps; messages name the hosts and the operation, never a path, which can hold ids | the transport's exception, the previous one, holds its own message, and the arguments in its trace hold the request with its Authorization header: log messages, never a dump of an exception | V14.2.1, V16.2.5 |
| Traffic read on the network (Search) | service-client's HttpTransport verifies the peer and its name and never follows a redirect, so credentials never reach another origin; credentials over plain HTTP to any host but the loopback are refused | plain HTTP without credentials is allowed; the certificate authority is PHP's OpenSSL setting (`openssl.cafile`, `openssl.capath`) | V12.3.1 |
| A request held by a cluster that does not answer | the transport's time limit, 30 seconds by default, and its size limit for an answer, 16 MiB by default | — | — |
| Shared state between requests | the client and the registry are immutable; the only mutable state is each driver's open client and the search connection's host in use, checked by the conformance suite | `watch()` holds for the connection: watch, read and transaction run in sequence | V15.4 |

## ASVS 5.0

The declared level is 2. The controls above map to these tests:

| Control | Test |
|---|---|
| Arguments in protocol order, keys prefixed | `CommandMappingTest` (every command), `PredisStackTest` |
| Prefix on keys in replies; literal SCAN pattern | `RedisKeyValueClientTest` (`aKeyOutsideThePrefixInAReplyIsReported`, `scanMatchesThePrefixLiterally`) |
| Whole-database commands refused under a prefix | `RedisKeyValueClientTest::commandsOfTheWholeDatabaseAreRefusedUnderAPrefix` |
| Errors thrown, never values | `PhpRedisConnectionTest`, `PredisConnectionTest`, `RepliesTest` (the `fail-closed` group) |
| Transactions reported | `RedisKeyValueClientTest`, `PredisStackTest` |
| A lost connection reported, never replaced in silence | `PhpRedisConnectionTest`, `PredisConnectionTest` (`aBrokenConnectionIsLostAndOpenedAgainOnTheNextCommand`); against a server, `RedisTestCase` (`aTransactionWhoseConnectionIsLostIsReportedAndDoesNotRun`, `aConnectionTheServerClosedIsReportedOnceAndThenReplaced`) |
| Pooled sockets cleared before use | `PhpRedisConnectionTest` (`aPersistentConnectionIsResetBeforeItSignsIn`, `aPersistentConnectionToAServerThatRefusesResetFails`); against a server, `RedisTestCase` (`aPersistentConnectionNeverWorksInTheDatabaseOfTheOneBefore`, `aPersistentConnectionNeverRunsAsTheUserOfTheOneBefore`) |
| Persistent sockets left half-way never used as they are | `PredisConnectionTest::aPersistentSocketOutOfStepIsReplaced`; against a server, `RedisTestCase::aTransactionThatAKilledRequestLeftOpenNeverTakesTheNextCommands`, `PredisTest::aReplyThatAKilledRequestLeftUnreadNeverReachesTheNextOne` |
| Credentials out of dumps and traces | `KeyValueConnectionParamsTest` (`thePasswordsStayOutOfDumps`, `thePasswordStaysOutOfStackTraces`), `PhpRedisConnectionTest::aRefusedSignInKeepsThePasswordOutOfTheTrace`; against a server, `RedisTestCase::aRefusedSignInKeepsThePasswordOutOfTheMessagesAndTheTraces` |
| No values in messages and events; the server's text kept out of messages | `ServerTextTest::anErrorReplyIsNamedByItsKindAndItsTextStaysOutOfTheMessage`, `RedisKeyValueClientTest::everyCommandAnsweredIsReportedWithoutKeysOrValues` |
| No shared mutable state | the conformance rules on static and service state |
| MongoDB failures thrown, never values | `MongoDocumentClientTest`, `TransactionTest`, `FailuresTest`, `ServerTextTest` (the `fail-closed` group) |
| MongoDB credentials out of the connection string, dumps and messages | `DocumentConnectionParamsTest` (`theCredentialsStayOutOfTheConnectionStringAndTheDump`, `theDumpShowsEverySettingButThePassword`), `MongoDbConnectionTest::aServerThatDoesNotAnswerFailsWithTheEndpointAndNoSecret` |
| Names checked before sending | `NamesTest`, `MongoDocumentClientTest::everyOperationChecksTheCollectionNameBeforeSending` |
| The server's text kept out of messages; the cause kept | `ServerTextTest` (`theServersTextStaysOutOfTheMessageAndInTheProperties`, `theSearchServersTextAndTheDetailsStayInTheProperties`, `theCauseIsKeptAsThePreviousException`) |
| No documents in events | `MongoDocumentClientTest::eachOperationReportsOneEventWithItsName` |
| Search failures thrown, never values | `RestSearchClientTest`, `FailuresTest`, `ServerTextTest`, `ReplyTest` and the integration suite (the `fail-closed` group) |
| Search names and ids checked; no pattern where one index is meant | `NamesAndJsonTest`, `RestSearchClientTest::aPatternNeverReachesAnApiThatTakesOneIndex`, `SearchTestCase::aPatternNeverDeletesIndexes` |
| Search credentials in the header only, over https, out of dumps and traces | `SearchConnectionParamsTest` (`theDumpHidesTheSecrets`, `refusedCredentialsStayOutOfTheTrace`), `HttpSearchConnectionTest` (`aRequestGoesToTheHostWithItsHeadersQueryAndBody`, `connectFailsWithTheEndpointAndNoSecret`) |
| A search write never sent twice | `HttpSearchConnectionTest::aWriteIsNeverSentTwice`, `SearchTestCase::aHostThatDoesNotAnswerFailsOrPassesTheReadOn` |
| No secrets committed | `kcode secret:scan` and its self-test |

## Supply Chain

- Runtime dependencies are `kariricode/contract`, `kariricode/exception`,
  `kariricode/service-client` (the HTTP transport of the Search family)
  and `psr/event-dispatcher`; no HTTP library from outside the
  ecosystem. The drivers (ext-redis, predis/predis, ext-mongodb with
  mongodb/mongodb) are suggested. No file or process access of its own
  beyond the streams the application hands to GridFsBucket; network
  access only to the configured stores, Sentinels and search hosts.
- `composer.lock` is committed, resolved from Packagist with a clean
  Composer home, with no path repository; `require-dev` holds
  predis/predis and mongodb/mongodb, which the suites run against, no QA
  tool. CI downloads MongoDB 9.0.9 from fastdl.mongodb.org,
  Elasticsearch 9.6.0 from artifacts.elastic.co and OpenSearch 3.10.1
  from artifacts.opensearch.org, checks each against its published
  checksum (SHA-256, SHA-512) and runs it on 127.0.0.1; the search
  servers run with their security off, which is for those throwaway
  nodes only.
- `composer security` validates the manifest and the lock, audits the
  lock and the toolchain lock (`.kcode/composer.lock`) for advisories,
  scans the tree for secrets (`kcode secret:scan`) and runs the
  `fail-closed` tests.
- `composer sbom` writes a CycloneDX 1.5 document (`kcode sbom`); CI
  keeps it as a build artifact.
- The toolchain is pinned in `devkit.php`; CI installs the DevKit release
  that `.github/workflows/ci.yml` names, after checking its signed tag,
  source commit, SHA-256 and attestation, pins every action by its full
  commit SHA and runs the dependency review on pull requests.
- Release tags are created by the maintainer (Specification 4.11.1 §32).

## Hardening checklist for applications

- Give each tenant or module its own prefix, and its own ACL user where
  the store supports it (`username`), with key patterns that match the
  prefix. Give the connection the password of that user too: with an empty
  one it does not sign in, and works as the default user of the server. When
  every client has a user of its own, turn the default user off (`ACL SETUSER
  default off`): a connection without a valid user and password then fails.
- Load scripts once (`scriptLoad()`) from constants and run them by SHA1;
  never build a script from input.
- Keep the store on a private network or behind a TLS tunnel until TLS
  is supported.
- Set `readTimeout` above the longest blocking wait (BLPOP, XREAD BLOCK).
- Treat 6201 as "unknown outcome": retry only idempotent commands.
- Listen to `CommandFailed` for metrics; the exception's previous holds
  the driver's message, which may name hosts: keep logs confidential.
  `CommandFailedException::$reply` can repeat keys and arguments: log it
  only where values may be logged.
- MongoDB: give the application a user whose roles reach only its
  database; turn TLS on outside a private network; cast every value
  from input to its scalar type before it goes into a filter; keep
  `$where`, `$function` and `$accumulator` out of anything built from
  input, or run the server with server-side JavaScript off.
- Treat WriteConcernException (6222) and TransactionException 6225 as
  "applied, or maybe applied": read before writing again.
- Search: use https and an API key or a user whose privileges reach only
  the application's indexes; put a private certificate authority in
  `openssl.cafile`; keep `script` built from constants, with values in
  its `params`, and put input in `match` or `simple_query_string`, never
  in `query_string`; treat 6201 as "unknown outcome"; give the transport
  a size limit above the largest page or bulk answer you expect.
