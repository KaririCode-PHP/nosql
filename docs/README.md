# NoSQL documentation

The **Key-Value** family speaks to Redis, Valkey and other stores of the
Redis protocol through one typed client. Every command is built by the
client and sent through phpredis or Predis exactly as written, so both
drivers apply the same key prefix, take the same values and return the
same results. Error replies throw coded exceptions instead of turning
into `false` or `0`; arguments Redis would reject fail before they are
sent. Transactions report a watched key that changed and a command that
failed inside EXEC; Sentinel finds the master.

The **Document** family runs MongoDB's CRUD operations, aggregations,
indexes, bulk writes, transactions and GridFS over the official
library. Documents come back as PHP arrays; writes are acknowledged by
a majority within a time limit; a duplicate key, a write concern that
was not met, a query past its time limit or a commit whose outcome is
unknown throws a coded exception, never a count of 0 (ADR-017,
ADR-018).

The **Search** family speaks the REST APIs Elasticsearch and OpenSearch
share, over the HTTP transport of kariricode/service-client: documents,
bulk requests, searches, scans, counts, indexes, mappings, aliases and
index templates. Searches never return part of their hits, a write to a
document that changed since it was read throws instead of overwriting
it, and a pattern never reaches an API that deletes one index (ADR-020,
ADR-021).

## Guides

- [Key-value stores](how-to/key-value.md)
- [Document stores](how-to/documents.md)
- [Search](how-to/search.md)
- [Events](how-to/events.md)
- [Error codes](reference/errors.md)
- [Upgrade](how-to/upgrade.md)

## Features

- **Over a hundred commands, typed**: keys, strings, hashes, lists,
  sets, sorted sets, streams, Lua scripts and server commands, grouped
  in narrow interfaces (`StreamCommands`, `StringCommands`, …) that
  `KeyValueClient` joins (ADR-002).
- **Two drivers, one behaviour**: phpredis (`rawcommand()`) and Predis
  (raw commands) send what the client built; replies are decoded by the
  client, by the Redis command reference (ADR-003, ADR-012).
- **Key prefix on every key**: keys, stream keys, Lua KEYS and channels;
  stripped from keys in replies; DBSIZE and FLUSHDB refused under a
  prefix (ADR-015).
- **Streams and consumer groups**: entries as `id => fields`, pending
  entries and stream info as values, `xGroupCreate()` that tells an
  existing group from a failure (ADR-008).
- **Transactions**: MULTI/EXEC over `Command` values, WATCH for
  optimistic locking, every outcome reported (ADR-016).
- **Sentinel**: the master is asked of each Sentinel in turn (ADR-009).
- **MongoDB over the official library**: the CRUD operations, find and
  modify, aggregations (arrays or `MongoDB\Builder`), bulk writes,
  indexes, collections and any command, with documents as PHP arrays
  (ADR-017).
- **Fail-closed MongoDB defaults**: majority writes within 10 seconds,
  `w: 0` refused, primary reads, 5 seconds to find a server,
  credentials never in the connection string (ADR-018).
- **Document transactions**: a callback runs in a session; MongoDB's
  transient errors run it again and an unknown commit is sent again,
  as the drivers' specification asks (ADR-019).
- **GridFS**: files larger than a document, streamed in and out
  (ADR-010).
- **Elasticsearch and OpenSearch through one client**: the REST APIs
  both servers answer the same way, the query DSL as arrays, every
  operation verified against both (ADR-020).
- **HTTP through kariricode/service-client**: no HTTP library from
  outside the ecosystem; reads pass to the next host when one does not
  answer, writes never run twice, credentials only in the Authorization
  header (ADR-021).
- **Fail-closed searches**: no partial results, conditional writes on
  the sequence number, bulk failures by position, a 429 with its
  Retry-After.
- **Events**: `CommandExecuted` and `CommandFailed` through PSR-14,
  with the operation's name and duration (ADR-013). `CommandFailed` also
  carries the exception, whose `$reply` and previous exception can quote
  keys or values: log its message and code, not the object.
- **Coded exceptions**: block NS 6200–6399 on kariricode/exception
  (ADR-006).

## Development

The quality gates run through KaririCode Devkit (`kcode`, the
release that [ci.yml](../.github/workflows/ci.yml) pins by version and SHA-256), with
the configs committed at the root; there is no QA tool in `require-dev`
(only predis/predis and mongodb/mongodb, which the suites run against),
no Docker and no Makefile. PhpRedisConnection's suite needs the redis
extension; the Key-Value integration suite needs a Redis server, named by
`NOSQL_REDIS_HOST`; the Document suite needs the mongodb extension and a
MongoDB replica set with test commands on, named by `NOSQL_MONGODB_HOSTS` and
`NOSQL_MONGODB_REPLICA_SET`; the Search suite needs Elasticsearch and
OpenSearch, named by `NOSQL_ELASTICSEARCH_URL` and
`NOSQL_OPENSEARCH_URL` (CONTRIBUTING.md). A suite whose server is not
named is skipped.

```bash
composer install     # the runtime and Predis, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # style, PHPStan, Psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan, fail-closed tests
composer sbom        # CycloneDX 1.5 to sbom.cdx.json
composer perf-cachegrind  # the instruction lanes of §13.4, under Valgrind
```

| Gate | Result |
|---|---|
| Tests | unit, integration and conformance suites; the Key-Value suite against the Redis server you name; the Document suite against MongoDB 9.0.9; the Search suite against Elasticsearch 9.6.0 and OpenSearch 3.10.1 |
| Static analysis | PHPStan level max (strict and PHPUnit rules), Psalm error level 1 |
| Mutation testing | MSI recorded by measured revision in [QD-V4103](quality/QD-V4103-COMPLIANCE.md) |
| Instruction counts | the lanes `nosql-keyvalue` and `nosql-search`, within 1% of their baseline (§13.4, [ADR-023](adr/ADR-023-instruction-lanes.md)) |
| Complexity | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4, cognitive ≤ 15 |
| End to end | every command on Redis 7.0 through both drivers (HEXPIRE and HTTL, which need Redis 7.4, as the server's error), Sentinel, ACL users (QD-V433 §2); every Document operation, failure and retry on MongoDB 9.0.9, fail points included; every Search operation and failure on Elasticsearch 9.6.0 and OpenSearch 3.10.1 (QD-V460) |

[CONTRIBUTING.md](../CONTRIBUTING.md) lists every gate; design decisions are
in [docs/adr](adr), the specification in [docs/spec](spec).

## Documentation

- [SPEC-001: kariricode/nosql 6.1.1](spec/SPEC-001-nosql.md)
- [Architecture decision records](adr) (23)
- [QD-V4111-COMPLIANCE](quality/QD-V4111-COMPLIANCE.md): gate results of 6.1.1 against Specification 4.11.1
- [QD-V4110-COMPLIANCE](quality/QD-V4110-COMPLIANCE.md): gate results of 6.1.0 against Specification 4.11.0
- [QD-V4103-COMPLIANCE: the 6.0.2 candidate, never released](quality/QD-V4103-COMPLIANCE.md)
- [QD-V480-COMPLIANCE: kariricode/nosql](quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/nosql](quality/QD-V460-COMPLIANCE.md)
- [QD-V433-COMPLIANCE: kariricode/nosql 4.0.0](quality/QD-V433-COMPLIANCE.md)
