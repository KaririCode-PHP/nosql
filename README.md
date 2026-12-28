# KaririCode NoSQL

[![CI](https://github.com/KaririCode-PHP/nosql/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/nosql/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/nosql)](https://packagist.org/packages/kariricode/nosql)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

Typed PHP clients for Redis, Valkey, MongoDB, Elasticsearch and OpenSearch.

## Contents

- [Overview](#overview)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Limits](#limits)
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

Access three families of data stores through explicit contracts and typed
clients. Use the same exception families and PSR-14 operation events across
all three.

| Family | Capabilities |
| --- | --- |
| Key-value | Redis and Valkey commands, streams, transactions and Sentinel |
| Document | MongoDB CRUD, aggregation, indexes, transactions and GridFS |
| Search | Elasticsearch and OpenSearch documents, queries, bulk writes and indexes |

Each client rejects invalid operations and unexpected replies instead of
reporting a false success. See the guides for supported operations and limits.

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

## Limits

- The Search family has no point-in-time searches, node sniffing or retries with backoff, and scans use scroll; each request opens its own connection; it is verified on Elasticsearch 9.6.0 and OpenSearch 3.10.1, one node each with security off ([ADR-020](docs/adr/ADR-020-search-family-over-the-shared-rest-apis.md), [ADR-021](docs/adr/ADR-021-search-connection-over-service-client.md), [SPEC-001 §13](docs/spec/SPEC-001-nosql.md)).
- The Document family has no change streams, client-side field level encryption or `timeoutMS`; it is verified on MongoDB 9.0.9 as a one-node replica set, not on sharded clusters or older servers ([SPEC-001 §13](docs/spec/SPEC-001-nosql.md)).
- Redis Cluster is not supported: use the driver directly ([ADR-009](docs/adr/ADR-009-sentinel-kept-cluster-withdrawn.md)).
- With Sentinel, the master is discovered when a connection opens: after a failover, the next connection finds the new master ([ADR-009](docs/adr/ADR-009-sentinel-kept-cluster-withdrawn.md)).
- Neither driver's own prefix, serializer or reply parsing is used ([ADR-003](docs/adr/ADR-003-two-redis-drivers-one-connection-contract.md)).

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
