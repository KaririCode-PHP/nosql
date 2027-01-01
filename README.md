# KaririCode NoSQL

[![CI](https://github.com/KaririCode-PHP/nosql/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/nosql/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/nosql)](https://packagist.org/packages/kariricode/nosql)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.1)

Typed PHP clients for Redis, Valkey, MongoDB, Elasticsearch and OpenSearch.

Each of these stores has its own drivers, and each driver its own way to report an
error, prefix a key or shape a reply. This library puts one typed client in front
of each family: key-value, document and search. Use it to keep sessions, counters
and rankings that expire, to pass orders between processes through a stream, to store
a product catalog and its files, or to add full-text search with facets to a shop.

It works in any PHP 8.4 project, without a framework. You need a running server only
for the families you use, and the driver of each one; the search family needs no
driver.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Application scenarios](#application-scenarios)
- [Limits](#limits)
- [Architecture](#architecture)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

Each family keeps what its store does well: there is no common query language and no
`find()` that means three different things. What the families share is the
way you work with them: typed methods and option objects, coded exceptions, named
connections and events. Your code depends on the client of a family, not on its
driver.

| You want to | Use | See |
|---|---|---|
| keep sessions and short-lived state that expires by itself | keys with a time to live, under your own prefix | [Key prefix](docs/how-to/key-value.md#key-prefix) |
| count, limit or rank | atomic counters and sorted sets | [Commands and types](docs/how-to/key-value.md#commands-and-types) |
| hand events to several workers and recover what one of them left | streams with consumer groups | [Streams](docs/how-to/key-value.md#streams) |
| store products or orders whose shape varies | the document client, with unique and expiring indexes | [Documents](docs/how-to/documents.md#queries-writes-and-indexes) |
| change several documents as one | document transactions | [Document transactions](docs/how-to/documents.md#document-transactions) |
| keep files next to the data | GridFS | [GridFS](docs/how-to/documents.md#gridfs) |
| search text, with facets and highlights | the search client | [Search](docs/how-to/search.md#search-elasticsearch-opensearch) |
| rebuild an index without stopping the search | bulk writes, templates and aliases that switch in one step | [Indexes, aliases and templates](docs/how-to/search.md#indexes-aliases-and-templates) |

A shop can use the three at once: Redis for sessions and order events, MongoDB for
the catalog, Elasticsearch for the search page.

**Boundaries.** The stores stay independent: copying data from one to another, and
what happens when one copy fails, is the application's work. There is no mapping of
objects to documents: you read and write PHP arrays. For relational data use
[`kariricode/database`](https://github.com/KaririCode-PHP/database) or
[`kariricode/orm`](https://github.com/KaririCode-PHP/orm); for a ready job queue, a cache with tags or
a rate limiter, look at [`kariricode/queue`](https://github.com/KaririCode-PHP/queue),
[`kariricode/cache`](https://github.com/KaririCode-PHP/cache) and
[`kariricode/rate-limiter`](https://github.com/KaririCode-PHP/rate-limiter).

## Features

| | Key-value | Document | Search |
|---|---|---|---|
| Servers | Redis; Valkey through the same protocol | MongoDB | Elasticsearch and OpenSearch, with one client |
| Driver | phpredis or Predis, with the same results | the official MongoDB library | none: HTTP through kariricode/service-client |
| Data | strings, hashes, lists, sets, sorted sets, streams | documents as PHP arrays; files in GridFS | JSON documents |
| Read many | `SCAN`, ranges by score or position | filters, projections, aggregation pipelines, distinct values and counts | the servers' query DSL, aggregations, highlights, scroll scans and counts |
| Write many | several commands in one transaction | bulk writes, with failures by position | bulk actions, with failures by position |
| Safe under concurrency | `WATCH` with `MULTI`/`EXEC`, Lua scripts | transactions, find-and-modify, unique indexes | writes conditional on the version you read |
| Administration | expiry, server information, keyspace counts | indexes (unique, partial, expiring) and collections | indexes, mappings, aliases and templates |
| Anything else | `execute()` sends any command | `runCommand()` | `request()` calls any API |
| Guide | [Key-value stores](docs/how-to/key-value.md) | [Document stores](docs/how-to/documents.md) | [Search](docs/how-to/search.md) |

**In every family**

- **Failures you can act on.** An error reply, a refused argument or a reply of the wrong
  shape throws; it never becomes `false`, `0` or an empty list. Each failure has a code,
  and its message holds no key, document or credential. [Errors](#errors)
- **Connections.** They open on first use. A registry holds them by name, checks that each
  store answers, for a readiness probe, and closes them at shutdown.
  [Connections, Sentinel and health](docs/how-to/key-value.md#connections-sentinel-and-health)
- **Events.** One PSR-14 event for each operation, with its name and duration. A failure
  event also carries the exception, whose `$reply` and previous exception can quote keys
  or values: log its message and code, not the object. [Operation events](docs/how-to/events.md)
- **Replaceable connections.** Each client works over a small interface, so a test or a
  driver of your own can stand behind it, as in [Usage](#usage).

**Defaults that change a choice**

- **Redis.** Clients with different key prefixes can share a connection, and `dbSize()` and
  `flushDb()`, which reach the whole database, are refused under a prefix. Sentinel
  finds the primary when a connection opens. [Key-value guide](docs/how-to/key-value.md)
- **MongoDB.** A write waits for the majority of the members, for up to 10 seconds, and
  unacknowledged writes are refused; reads go to the primary. You can change the
  write concern, the read preference and the read concern.
  [MongoDB connections](docs/how-to/documents.md#mongodb-connections)
- **Search.** A search, a scan or a count that loses a shard fails instead of returning part
  of the result. Reads try the next host; a write goes to one host and is never sent twice.
  [Search connections](docs/how-to/search.md#search-connections)

## Requirements

- PHP ^8.4
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.14.1
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^3.0
- [kariricode/service-client](https://github.com/KaririCode-PHP/service-client) ^6.0
- [psr/event-dispatcher](https://packagist.org/packages/psr/event-dispatcher)
  ^1.0

## Installation

```bash
composer require kariricode/nosql
```

Then the driver of each family you use:

| Family | Install |
|---|---|
| Key-value | the redis extension (phpredis 6.1 or later), or `composer require 'predis/predis:^3.9.0'` |
| Document | the mongodb extension (2.5 or later) and `composer require 'mongodb/mongodb:^2.5'` |
| Search | nothing more |

Earlier releases of Predis 3 have published security advisories, and those
before 3.8.1 fail with a fatal error beside psr/http-message 1.0
(SPEC-001 L-7).

## Usage

This file needs no server: the connection is a small class that answers with a
recorded reply, as a test of yours would do. It shows the client adding the prefix
and reading the reply.

```php
<?php

declare(strict_types=1);

use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;

require_once 'vendor/autoload.php';

$connection = new class implements RedisConnection {
    public function connect(): void {}
    public function disconnect(): void {}
    public function isConnected(): bool { return true; }
    public function ping(): bool { return true; }

    public function execute(string $command, array $arguments): bool|int|string|array|null
    {
        assert($command === 'GET' && $arguments === ['shop:greeting']);

        return 'hello'; // the recorded reply
    }
};

$redis = new RedisKeyValueClient($connection, prefix: 'shop:');
$greeting = $redis->get('greeting');
assert($greeting === 'hello');
echo $greeting, PHP_EOL;
```

Save as `example.php` in the Composer project and run:

```bash
php -d zend.assertions=1 -d assert.exception=1 example.php
```

Expected output: `hello`. For a real server, replace the connection, as below.

## Application scenarios

These examples need a server on the local default port and the driver of the family.
Use a server that holds nothing else, never production. Save each one in its own
file, after `<?php` and `declare(strict_types=1);`, next to `vendor/`.

### Redis and Valkey: expiring state and rankings

With Predis installed and Redis or Valkey listening on the local default port:

```php
// illustrative — requires a disposable local Redis or Valkey instance
use KaririCode\NoSql\Core\Driver\KeyValue\PredisConnection;
use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;

require_once 'vendor/autoload.php';

$redis = new RedisKeyValueClient(
    new PredisConnection(new KeyValueConnectionParams()),
    prefix: 'demo:',
);

$redis->set('session:42', 'active', ttl: 1800);
$redis->zAdd('ranking', ['ana' => 9500, 'bia' => 8700]);

assert($redis->get('session:42') === 'active');
print_r($redis->zRevRangeWithScores('ranking', 0, 1));
```

Use the same client with phpredis by changing the connection driver.
For asynchronous workflows, explore [streams and consumer groups](docs/how-to/key-value.md#streams),
pending entries, claims and acknowledgments. A key prefix is namespacing,
not an authorization boundary.

### MongoDB: store and query documents

With the MongoDB extension and official library installed and a disposable
local MongoDB deployment:

```php
// illustrative — requires a disposable local MongoDB instance
use KaririCode\NoSql\Core\Document\MongoDocumentClient;
use KaririCode\NoSql\Core\Driver\Document\MongoDbConnection;
use KaririCode\NoSql\ValueObject\DocumentConnectionParams;
use KaririCode\NoSql\ValueObject\FindOptions;

require_once 'vendor/autoload.php';

$mongo = new MongoDocumentClient(
    new MongoDbConnection(new DocumentConnectionParams(database: 'demo')),
);

$id = $mongo->insertOne('products', ['name' => 'Keyboard', 'price' => 99.90]);
$product = $mongo->findOne('products', ['_id' => $id]);
assert($product['name'] === 'Keyboard');

foreach ($mongo->find('products', [], new FindOptions(limit: 10)) as $item) {
    echo $item['name'], PHP_EOL;
}
```

Extend this to [aggregation pipelines, bulk writes, transactions and GridFS](docs/how-to/documents.md).
Transaction callbacks can run again on transient errors; transactions require a
replica set or sharded cluster.

### Elasticsearch and OpenSearch: index and find products

With a disposable search engine on the local default port:

```php
// illustrative — requires a disposable local Elasticsearch or OpenSearch instance
use KaririCode\NoSql\Core\Driver\Search\HttpSearchConnection;
use KaririCode\NoSql\Core\Search\RestSearchClient;
use KaririCode\NoSql\Enum\Refresh;
use KaririCode\NoSql\ValueObject\SearchConnectionParams;
use KaririCode\NoSql\ValueObject\WriteOptions;

require_once 'vendor/autoload.php';

$search = new RestSearchClient(
    new HttpSearchConnection(new SearchConnectionParams()),
);

$search->index('demo-products', ['name' => 'Mechanical keyboard'], '42',
    new WriteOptions(refresh: Refresh::WaitFor));

$result = $search->search('demo-products', [
    'query' => ['match' => ['name' => 'keyboard']],
]);

foreach ($result->hits as $hit) {
    echo $hit->source['name'], PHP_EOL;
}
```

Add [facets, bulk indexing, conditional updates, aliases and templates](docs/how-to/search.md)
without replacing the client when moving between the supported search engines.

## Limits

**Key-value**

- No TLS to Redis, no Redis Cluster and no subscriptions, only `PUBLISH` ([SPEC-001 §13](docs/spec/SPEC-001-nosql.md#13-known-limitations), [ADR-009](docs/adr/ADR-009-sentinel-kept-cluster-withdrawn.md)).
- Verified on Redis 7.0.15; CI runs connections and transactions through both drivers on Redis 7.4. Valkey has not been run, and the expiry of a hash field, which needs Redis 7.4 or Valkey 9.0, is checked by unit tests alone ([SPEC-001 §13](docs/spec/SPEC-001-nosql.md#13-known-limitations)).
- Persistent connections through phpredis need Redis 6.2 or later. Two persistent connections that one process holds with the same server, database and user need a `name` each; without one they can share a socket, and with it one `watch()` ([Connections, Sentinel and health](docs/how-to/key-value.md#connections-sentinel-and-health)).
- With Sentinel, the primary is discovered when a connection opens: after a failover, the next connection finds the new one ([ADR-009](docs/adr/ADR-009-sentinel-kept-cluster-withdrawn.md)).
- Redis does not roll back: when a command fails inside a transaction, the others have run, and the client throws ([ADR-016](docs/adr/ADR-016-transactions-and-the-generic-command.md)).
- A key prefix separates names; it is not an access rule ([ADR-015](docs/adr/ADR-015-the-key-prefix-belongs-to-the-client.md)).
- Values are strings: the application encodes anything else. Neither driver's own prefix, serializer or reply parsing is used ([ADR-014](docs/adr/ADR-014-values-are-strings.md), [ADR-003](docs/adr/ADR-003-two-redis-drivers-one-connection-contract.md)).

**Document**

- No change streams, client-side field level encryption or `timeoutMS`. It is verified on MongoDB 9.0.9 as a one-node replica set, not on sharded clusters or older servers ([SPEC-001 §13](docs/spec/SPEC-001-nosql.md#13-known-limitations)).
- Transactions need a replica set or a sharded cluster. The work can run more than once, so it must be safe to repeat, and a commit can end unconfirmed ([ADR-019](docs/adr/ADR-019-document-transactions-and-retries.md)).
- TLS to MongoDB is off until you turn it on ([MongoDB connections](docs/how-to/documents.md#mongodb-connections)).

**Search**

- No point-in-time searches, node sniffing or retries with backoff; scans use scroll; each request opens its own connection ([ADR-020](docs/adr/ADR-020-search-family-over-the-shared-rest-apis.md), [ADR-021](docs/adr/ADR-021-search-connection-over-service-client.md)).
- Verified on Elasticsearch 9.6.0 and OpenSearch 3.10.1, one node each with security off ([SPEC-001 §13](docs/spec/SPEC-001-nosql.md#13-known-limitations)).
- A write that gets no answer may have run: the client says so and does not send it again ([Search connections](docs/how-to/search.md#search-connections)).

## Architecture

```text
Application services
    |
    +-- KeyValueClient --> RedisConnection --> phpredis / Predis --> Redis / Valkey
    +-- DocumentClient --> DocumentConnection --> MongoDB driver --> MongoDB
    +-- SearchClient   --> SearchConnection --> Service Client --> Elasticsearch / OpenSearch

ConnectionRegistry: named connections, health checks and shutdown
PSR-14 events: operation timing and failures across all three families
```

The typed clients own command validation, reply mapping and their native
operation semantics. Connection adapters own transport and lifecycle.
[Contract](https://github.com/KaririCode-PHP/contract) and
[Exception](https://github.com/KaririCode-PHP/exception) supply ecosystem
conventions; [Service Client](https://github.com/KaririCode-PHP/service-client)
supplies the Search transport. The package complements
[Database](https://github.com/KaririCode-PHP/database) for relational workloads.
See [ADR-001](docs/adr/ADR-001-three-families-delivered-when-verifiable.md)
and [SPEC-001](docs/spec/SPEC-001-nosql.md) for the architecture and full contracts.

## Errors

All failures implement `NoSqlException` and carry a code from the NS
6200–6399 range. Each code has its own final class; related ones share an
interface, so one `catch` takes them all
([ADR-022](docs/adr/ADR-022-one-class-per-failure.md)).

| Catch | Codes | When |
|---|---|---|
| `ConnectionException` | 6200–6202 | the store is away, refused the credentials or was lost while a command ran |
| `CommandFailedException` | 6220, 6260, 6300 | the server refused the command, or a search cluster answered it without every shard |
| `DuplicateKeyException`, `VersionConflictException` | 6221, 6301 | a unique value repeats, or the document changed since it was read |
| `WriteConcernException` | 6222 | the write ran, but not enough members confirmed it in time |
| `BulkWriteFailedException`, `SearchBulkFailedException` | 6223, 6302 | part of a bulk request failed; the exception says which part |
| `OperationTimedOutException` | 6224, 6303 | the server passed the time limit |
| `TransactionException` | 6225, 6262, 6263 | a transaction was aborted, failed or ended unconfirmed |
| `ArgumentException` | 6226, 6264, 6265, 6306 | an argument was refused before it was sent |
| `FileNotFoundException`, `IndexNotFoundException` | 6227, 6305 | there is no such file or index |
| `UnexpectedReplyException` | 6228, 6261, 6307 | the reply does not have the shape of its command |
| `RejectedException` | 6304 | the search cluster has no capacity now (429) |
| `ConfigurationException`, `ConnectionNotFoundException` | 6370, 6371, 6373; 6372 | an option, a driver or a named connection is wrong or missing |

The [exception reference](docs/reference/errors.md) lists each class with its
named constructors and the data it carries.

## Conformance

This revision declares KaririCode Specification 4.11.1, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4111-COMPLIANCE](docs/quality/QD-V4111-COMPLIANCE.md).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | NS 6200–6399 |

The ASVS 5.0 requirements the package touches are mapped in [SECURITY.md](SECURITY.md); the records of earlier versions are in the [documentation index](docs/README.md#documentation).

## Compatibility

The 105 public types tagged `@api` are covered: within 6.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.11.1 §32.3). Message texts, performance and cache or serialized formats are not part of the promise.

6.1.0 makes five exceptions, for security and to correct wrong results:

- A persistent connection through phpredis needs Redis 6.2 or later, or Valkey; an older server fails with `ConnectionFailedException`. Where `redis.pconnect.pooling_enabled` is off, opening such a connection also ends the `watch()` of another one that the process holds with the same server, database and user ([ADR-003](docs/adr/ADR-003-two-redis-drivers-one-connection-contract.md)).
- phpredis no longer replaces a lost connection by itself: the command that meets it throws `ConnectionLostException`, also when the server closed the connection while it was idle ([ADR-003](docs/adr/ADR-003-two-redis-drivers-one-connection-contract.md)).
- The names of indexes, aliases and templates, and the patterns of reads, may not hold `%` ([ADR-020](docs/adr/ADR-020-search-family-over-the-shared-rest-apis.md)).
- `scan()` and `count()` throw `SearchRequestFailedException` when a shard did not take part ([ADR-020](docs/adr/ADR-020-search-family-over-the-shared-rest-apis.md)).
- An answer of the search cluster that stops before its end, or whose headers or length are malformed, is a failure, not a shorter answer ([ADR-021](docs/adr/ADR-021-search-connection-over-service-client.md)).

6.2.0 makes three exceptions more, for the same reasons:

- A `username` without a password is refused when the parameters of a key-value connection or of its Sentinels are built: the connection used to work as the default user of the server ([ADR-003](docs/adr/ADR-003-two-redis-drivers-one-connection-contract.md)).
- `refresh()` throws `SearchRequestFailedException` when a shard failed ([ADR-020](docs/adr/ADR-020-search-family-over-the-shared-rest-apis.md)).
- With a transport of your own, an open circuit is `ConnectionFailedException` (6200), a server error that a circuit breaker reports is the answer it holds, and an answer that the transport cannot decode is `UnexpectedReplyException` (6307). All three were `ArgumentException` (6306) ([ADR-021](docs/adr/ADR-021-search-connection-over-service-client.md)).

Internal and experimental types are outside this promise. See the [upgrade guide](docs/how-to/upgrade.md).

## Development

The tools come from
[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`), with
the configs committed at the root. Install once the release that
[ci.yml](.github/workflows/ci.yml) pins by version and SHA-256, then run the
commands below. [CONTRIBUTING.md](CONTRIBUTING.md) describes the servers and
extensions that the integration suites need.

```bash
composer install          # the runtime and the drivers' libraries, from composer.lock
kcode init                # the toolchain pinned in devkit.php, into .kcode/
composer check            # style, PHPStan, Psalm, complexity, the suites, mutation
composer security         # validate, audit of both locks, secret scan, fail-closed tests
composer sbom             # CycloneDX 1.5 to sbom.cdx.json
composer perf-cachegrind  # the instruction lanes, under Valgrind
```

## Documentation

| Guide | Purpose |
| --- | --- |
| [Key-value stores](docs/how-to/key-value.md) | Redis, Valkey, streams and Sentinel |
| [Document stores](docs/how-to/documents.md) | MongoDB, transactions and GridFS |
| [Search](docs/how-to/search.md) | Elasticsearch and OpenSearch |
| [Events](docs/how-to/events.md) | Operation events and monitoring |
| [Error codes](docs/reference/errors.md) | Each exception, its family and its data |
| [Upgrading](docs/how-to/upgrade.md) | Migrate from 5.x to 6.x |

See the [documentation index](docs/README.md) for architecture, decisions and quality evidence.

## Security

See [SECURITY.md](SECURITY.md) for the threat model and the ASVS 5.0
mapping, and SPEC-001 §11 for the fail-closed cases. TLS to MongoDB and
to a search cluster is offered, with certificate checks always on, and
search credentials need https unless the host is the loopback; TLS to
Redis, Redis Cluster and subscriptions are not offered (SPEC-001 §13).

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/nosql/issues); pull requests
must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
