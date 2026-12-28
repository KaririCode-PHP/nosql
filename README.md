# KaririCode NoSQL

[![CI](https://github.com/KaririCode-PHP/nosql/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/nosql/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/nosql)](https://packagist.org/packages/kariricode/nosql)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

Typed PHP clients for Redis, Valkey, MongoDB, Elasticsearch and OpenSearch.

Build applications that need fast key-value access, durable document storage
and full-text search without coupling business logic to individual drivers.
Use one, two or all three storage families in the same PHP application:
from expiring session data and order-event streams to product catalogs,
file storage, search facets and operational dashboards.

Each family exposes its native capabilities through typed contracts,
explicit connection settings and consistent operation events and errors.
No KaririCode Framework application is required.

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

Choose the store that fits each workload, rather than forcing unrelated
data models into a lowest-common-denominator abstraction. The clients
preserve the native semantics of their families.

| Storage family | Engines | What you can build |
| --- | --- | --- |
| Key-value | Redis, Valkey | Expiring session data, counters, rankings, work queues, event streams and application caches |
| Document | MongoDB | Product catalogs, order histories, flexible records, analytics pipelines and large-file repositories |
| Search | Elasticsearch, OpenSearch | Full-text product search, faceted navigation, searchable knowledge collections and aggregated reports |

For example, a commerce application can use Redis for short-lived state
and order events, MongoDB for its catalog and GridFS attachments, and
Elasticsearch or OpenSearch for the searchable product index. The stores
remain independent: application code owns cross-store synchronization
and consistency.

## Features

| Capability | Key-value | Document | Search |
| --- | --- | --- | --- |
| Data operations | Keys, strings, hashes, lists, sets and sorted sets | CRUD, find-and-modify, collections and bulk writes | Index, retrieve, update, delete and bulk actions |
| Query and iteration | Lazy SCAN, score ranges and set operations | Lazy find, aggregation pipelines, distinct and counts | Native query DSL, aggregations, scroll scans and counts |
| Concurrent work | WATCH/MULTI/EXEC, Lua scripts, streams, consumer groups and acknowledgments | Session-bound transactions, retryable operations, acknowledged writes | Conditional writes with sequence number and primary term |
| Administration | TTL, server commands and Sentinel discovery | Unique, partial and TTL indexes; GridFS | Index mappings, aliases, templates and refresh |
| Drivers and transport | phpredis or Predis | Official MongoDB PHP library | KaririCode Service Client HTTP transport |

**Design properties shared across the families:**

- **Typed, family-specific contracts.** Depend on the required client;
  do not make domain logic depend on the selected driver.
- **Explicit failure semantics.** Invalid arguments and unexpected replies
  fail rather than silently becoming empty results or successful writes.
  Transaction conflicts and partial bulk failures retain their meaning.
- **Connection lifecycle.** Named connections, typed lookup, readiness
  checks and coordinated shutdown belong to the connection registry.
- **Observability.** PSR-14 operation events expose operation names,
  duration and failures without including keys, filters or documents.
- **Driver portability within a family.** Redis and Valkey share the
  Redis client; Elasticsearch and OpenSearch share the REST client.
  This is not SQL emulation or transparent migration between data models.

## Requirements

- PHP ^8.4
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.14.1
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^2.1.4
- [kariricode/service-client](https://github.com/KaririCode-PHP/service-client) ^5.0
- [psr/event-dispatcher](https://packagist.org/packages/psr/event-dispatcher)
  ^1.0

## Installation

```bash
composer require kariricode/nosql
```

Then the driver of each family you use. Key-Value: the redis extension
(phpredis 6.1 or later), or `composer require 'predis/predis:^3.8.2'` (use a maintained, patched
version; development lock 3.8.2). Document: the mongodb extension (`pecl install mongodb`, 2.5 or
later) and `composer require mongodb/mongodb` (2.5 or later). Search:
nothing more; its HTTP transport comes with kariricode/service-client.
PHP 8.4 or later.

Predis 3 needs psr/http-message 2, which Composer installs unless
another package holds version 1: every Predis 3 release accepts
version 1, but then fails with a fatal error when it opens a connection
(SPEC-001 L-7).

## Usage

Start with this executable, server-independent example. The real typed
client sends commands through an explicitly scripted connection; this
shows how the prefix is applied and how the reply is decoded without
pretending to connect to Redis.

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

Expected output: `hello`. For a live connection, follow the [key-value guide](docs/how-to/key-value.md).

## Application scenarios

These short examples use actual public APIs. Run them against disposable local
services with the corresponding drivers installed (never production). Save
each example in a separate PHP file, starting with `<?php` and
`declare(strict_types=1);`, then run it as shown in Usage. The service-independent
tutorial above is the executable example used by the documentation gate.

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

- The Search family has no point-in-time searches, node sniffing or retries with backoff, and scans use scroll; each request opens its own connection; it is verified on Elasticsearch 9.6.0 and OpenSearch 3.10.1, one node each with security off ([ADR-020](docs/adr/ADR-020-search-family-over-the-shared-rest-apis.md), [ADR-021](docs/adr/ADR-021-search-connection-over-service-client.md), [SPEC-001 §13](docs/spec/SPEC-001-nosql.md)).
- The Document family has no change streams, client-side field level encryption or `timeoutMS`; it is verified on MongoDB 9.0.9 as a one-node replica set, not on sharded clusters or older servers ([SPEC-001 §13](docs/spec/SPEC-001-nosql.md)).
- Redis Cluster is not supported: use the driver directly ([ADR-009](docs/adr/ADR-009-sentinel-kept-cluster-withdrawn.md)).
- With Sentinel, the master is discovered when a connection opens: after a failover, the next connection finds the new master ([ADR-009](docs/adr/ADR-009-sentinel-kept-cluster-withdrawn.md)).
- Neither driver's own prefix, serializer or reply parsing is used ([ADR-003](docs/adr/ADR-003-two-redis-drivers-one-connection-contract.md)).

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
6200–6399 range. See [ADR-022](docs/adr/ADR-022-one-class-per-failure.md) and
the [complete exception catalog](docs/reference/errors.md).

| Code | Exception |
| --- | --- |
| 6200 | `ConnectionFailedException` |
| 6220 | `DocumentCommandFailedException` |
| 6260 | `KeyValueCommandFailedException` |
| 6300 | `SearchRequestFailedException` |

## Conformance

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). The [6.0.2 verification record](docs/quality/QD-V4103-COMPLIANCE.md) identifies measured revisions and outstanding admission controls. The [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md) record is historical; it does not establish admission for later revisions.

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | NS 6200–6399 |

## Compatibility

The 105 public types tagged `@api` are covered: within 6.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.8 §32.3). Message texts, performance and cache or serialized formats are not part of the promise.

Internal and experimental types are outside this promise. See the [upgrade guide](docs/how-to/upgrade.md).

## Development

Use [KaririCode DevKit](https://github.com/KaririCode-PHP/devkit) (`kcode`).
The required extension and server fixtures are described in
[CONTRIBUTING.md](CONTRIBUTING.md).

```bash
composer install
kcode init
composer check
composer security
composer sbom
composer perf-cachegrind
```

## Documentation

| Guide | Purpose |
| --- | --- |
| [Key-value stores](docs/how-to/key-value.md) | Redis, Valkey, streams and Sentinel |
| [Document stores](docs/how-to/documents.md) | MongoDB, transactions and GridFS |
| [Search](docs/how-to/search.md) | Elasticsearch and OpenSearch |
| [Events](docs/how-to/events.md) | Operation events and monitoring |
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
