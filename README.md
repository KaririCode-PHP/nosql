# KaririCode NoSQL

[![CI](https://github.com/KaririCode-PHP/nosql/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/nosql/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/nosql)](https://packagist.org/packages/kariricode/nosql)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)

Redis, Valkey and MongoDB for PHP 8.4 through typed clients, with coded exceptions and PSR-14 events.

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

The **Search** family (Elasticsearch, OpenSearch) follows once it has
been verified against its server (ADR-001).

## Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Commands and types](#commands-and-types)
- [Key prefix](#key-prefix)
- [Streams](#streams)
- [Transactions and scripts](#transactions-and-scripts)
- [Connections, Sentinel and health](#connections-sentinel-and-health)
- [Documents (MongoDB)](#documents-mongodb)
- [Queries, writes and indexes](#queries-writes-and-indexes)
- [Document transactions](#document-transactions)
- [GridFS](#gridfs)
- [MongoDB connections](#mongodb-connections)
- [Events](#events)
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
- **Events**: `CommandExecuted` and `CommandFailed` through PSR-14,
  without keys, values or documents (ADR-013).
- **Coded exceptions**: block NS 6200–6399 on kariricode/exception
  (ADR-006).

## Requirements

- PHP ^8.4
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.14.1
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^2.1.4
- [psr/event-dispatcher](https://packagist.org/packages/psr/event-dispatcher)
  ^1.0

## Installation

```bash
composer require kariricode/nosql
```

Then the driver of each family you use. Key-Value: the redis extension
(phpredis 6.1 or later), or `composer require predis/predis` (3.0 or
later). Document: the mongodb extension (`pecl install mongodb`, 2.5 or
later) and `composer require mongodb/mongodb` (2.5 or later). PHP 8.4
or later.

Predis 3 needs psr/http-message 2, which Composer installs unless
another package holds version 1: every Predis 3 release accepts
version 1, but then fails with a fatal error when it opens a connection
(SPEC-001 L-7).

## Usage

```php
// illustrative — needs a Redis server
use KaririCode\NoSql\Driver\KeyValue\PhpRedisConnection;
use KaririCode\NoSql\KeyValue\RedisKeyValueClient;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;

$connection = new PhpRedisConnection(new KeyValueConnectionParams(host: 'redis.internal', password: $secret));
$redis = new RedisKeyValueClient($connection, prefix: 'shop:');

$redis->set('greeting', 'hello', ttl: 60);       // SET shop:greeting hello EX 60
$redis->get('greeting');                          // 'hello'
$redis->incr('visits');                           // 1
$redis->hMSet('user:1', ['name' => 'Ana', 'role' => 'admin']);
$redis->hGetAll('user:1');                        // ['name' => 'Ana', 'role' => 'admin']
$redis->zAdd('ranking', ['ana' => 9500, 'bia' => 8700]);
$redis->zRevRangeWithScores('ranking', 0, 9);     // ['ana' => 9500.0, 'bia' => 8700.0]
```

`PredisConnection` takes the same parameters. Connections open on the
first command; `$connection->connect()` opens one ahead of time, so a
wrong address fails while the application boots.

## Commands and types

Values are strings, as Redis keeps them: encode structured values before
writing (`json_encode()`, kariricode/serializer). Counters are `int`;
`incrByFloat()`, `zIncrBy()` and scores are `float`, `INF` and `-INF`
included; flags are `bool`.

```php
// illustrative — needs a Redis server
use KaririCode\NoSql\Enum\Aggregate;
use KaririCode\NoSql\ValueObject\Limit;
use KaririCode\NoSql\Enum\ListPosition;

$acquired = $redis->setNx('lock:report', $owner, ttl: 30);   // the usual way to take a lock
$values = $redis->mget('a', 'b');                            // ['1', null]
$redis->lInsert('steps', ListPosition::Before, 'deploy', 'test');
[$queue, $job] = $redis->blPop(['jobs:high', 'jobs:low'], 5.0) ?? [null, null];
$page = $redis->zRangeByScore('ranking', '(1000', '+inf', new Limit(offset: 0, count: 10));
$redis->zUnionStore('ranking:all', ['ranking:a', 'ranking:b'], [1, 2], Aggregate::Max);

foreach ($redis->scan('session:*') as $key) {   // pages fetched as the loop asks
    $redis->expire($key, 1800);
}
```

Maps come back as PHP arrays keyed by field or member; a name that is a
decimal integer becomes an integer key, as in any PHP array. Arguments
Redis would reject fail with `ArgumentException` (6264) before anything
is sent: an expiry below one second, an empty list of keys, a count
below one, a malformed score bound, NaN.

## Key prefix

The prefix goes in front of every key, every Lua KEYS entry and every
channel, and is stripped from the keys that replies return. Clients with
different prefixes can share one connection:

```php
// illustrative — needs a Redis server
use KaririCode\NoSql\KeyValue\RedisKeyValueClient;

$acme = new RedisKeyValueClient($connection, prefix: 'tenant:acme:');
$globex = new RedisKeyValueClient($connection, prefix: 'tenant:globex:');

$acme->scan('*');      // only tenant:acme: keys, prefix stripped
$acme->flushDb();      // ArgumentException 6265: FLUSHDB reaches every key of the database
```

SCAN matches the prefix literally, so `[`, `*` and `?` in a prefix
match only themselves.

## Streams

```php
// illustrative — needs a Redis server
use KaririCode\NoSql\ValueObject\Consumer;
use KaririCode\NoSql\ValueObject\PendingRange;
use KaririCode\NoSql\ValueObject\StreamReadOptions;
use KaririCode\NoSql\ValueObject\StreamTrim;

$redis->xGroupCreate('orders', 'billing', '0', mkStream: true);   // false when the group exists
$redis->xAdd('orders', ['id' => '42', 'total' => '99.90'], trim: new StreamTrim(100_000, approximate: true));

$worker = new Consumer(group: 'billing', name: 'worker-1');
foreach ($redis->xReadGroup($worker, ['orders' => '>'], new StreamReadOptions(count: 10, blockMs: 5_000)) as $stream => $entries) {
    foreach ($entries as $id => $fields) {
        // handle $fields['id'] …
    }
    $redis->xAck($stream, 'billing', ...array_keys($entries));
}

foreach ($redis->xPending('orders', 'billing', new PendingRange(count: 100)) as $entry) {
    if ($entry->idleMs > 60_000) {
        $redis->xClaim('orders', new Consumer('billing', 'worker-2'), 60_000, $entry->id);
    }
}
```

## Transactions and scripts

```php
// illustrative — needs a Redis server
use KaririCode\NoSql\KeyValue\Command;
use KaririCode\NoSql\KeyValue\Key;

$redis->watch('stock');
$left = (int) $redis->get('stock');

try {
    $redis->transaction(
        new Command('SET', [new Key('stock'), (string) ($left - 1)]),
        new Command('RPUSH', [new Key('shipments'), 'order-42']),
    );
} catch (TransactionException $e) {
    // 6263: `stock` changed, nothing ran, read again; 6262: a command failed and the others ran
}

$sha = $redis->scriptLoad('return redis.call("INCRBY", KEYS[1], ARGV[1])');
$redis->evalSha($sha, ['visits'], [5]);
$redis->execute(new Command('OBJECT', ['ENCODING', new Key('visits')]));   // any command, under the prefix
```

`Key` marks the arguments the prefix applies to. Script sources are
code: build them from constants, never from input.

## Connections, Sentinel and health

```php
// illustrative — needs a Redis server
use KaririCode\NoSql\Connection\ConnectionRegistry;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
use KaririCode\NoSql\Driver\KeyValue\PhpRedisConnection;
use KaririCode\NoSql\Driver\KeyValue\PredisConnection;
use KaririCode\NoSql\KeyValue\RedisKeyValueClient;
use KaririCode\NoSql\ValueObject\SentinelConfig;

$params = new KeyValueConnectionParams(
    database: 2,
    username: 'app',            // Redis 6 ACL user
    password: $secret,
    timeout: 2.0,
    readTimeout: 10.0,          // longer than the longest blocking wait
    persistent: true,           // one socket per database and user
    sentinel: new SentinelConfig(['10.0.0.1:26379', '10.0.0.2:26379'], 'mymaster'),
);

$connections = new ConnectionRegistry([
    'cache' => new PhpRedisConnection($params),
    'queue' => new PredisConnection(new KeyValueConnectionParams(host: 'queue.internal')),
]);

$cache = new RedisKeyValueClient($connections->keyValue('cache'), prefix: 'cache:');
$ready = !in_array(false, $connections->healthCheck(), true);   // readiness probe
$connections->disconnectAll();
```

The password stays out of debug dumps and stack traces. With a Sentinel
configuration, the connection asks each Sentinel in turn for the
master's address when it opens.

## Documents (MongoDB)

```php
// illustrative — needs a MongoDB replica set
use KaririCode\NoSql\Document\MongoDocumentClient;
use KaririCode\NoSql\Driver\Document\MongoDbConnection;
use KaririCode\NoSql\ValueObject\DocumentConnectionParams;
use KaririCode\NoSql\ValueObject\FindOptions;

$connection = new MongoDbConnection(new DocumentConnectionParams(
    database: 'shop',
    hosts: ['db1.internal:27017', 'db2.internal:27017', 'db3.internal:27017'],
    replicaSet: 'rs0',
    username: 'shop',
    password: $secret,
    tls: true,
));
$mongo = new MongoDocumentClient($connection);

$id = $mongo->insertOne('orders', ['number' => 1042, 'status' => 'open', 'total' => 99.9]);   // an ObjectId
$mongo->updateOne('orders', ['_id' => $id], ['$set' => ['status' => 'paid']]);              // matched 1, modified 1
$order = $mongo->findOne('orders', ['_id' => $id]);                                         // ['_id' => ObjectId, 'number' => 1042, …]

foreach ($mongo->find('orders', ['status' => 'paid'], new FindOptions(sort: ['number' => -1], limit: 20)) as $order) {
    // each $order is an array; the cursor fetches the next batch as the loop goes
}
```

Documents come back as PHP arrays at every depth; BSON values
(`ObjectId`, `UTCDateTime`, `Decimal128`) stay the library's objects.
Cast input to the type it should have before it goes into a filter: an
array from input can carry an operator (`['$ne' => '']`) (SPEC-001
§10.1).

## Queries, writes and indexes

```php
// illustrative — needs a MongoDB replica set
use KaririCode\NoSql\Enum\ReturnDocument;
use KaririCode\NoSql\ValueObject\AggregateOptions;
use KaririCode\NoSql\ValueObject\BulkOperation;
use KaririCode\NoSql\ValueObject\FindAndModifyOptions;
use KaririCode\NoSql\ValueObject\IndexOptions;
use MongoDB\Builder\Pipeline;
use MongoDB\Builder\Query;
use MongoDB\Builder\Stage;

$mongo->createIndex('orders', ['number' => 1], new IndexOptions(unique: true));
$mongo->createIndex('sessions', ['seenAt' => 1], new IndexOptions(expireAfterSeconds: 3600));

$result = $mongo->bulkWrite('orders', [
    BulkOperation::insertOne(['number' => 1043, 'status' => 'open']),
    BulkOperation::updateMany(['status' => 'open'], ['$set' => ['reviewed' => true]]),
    BulkOperation::deleteOne(['number' => 1001]),
]);                                                          // BulkWriteResult: what took effect

$counter = $mongo->findOneAndUpdate('counters', ['_id' => 'invoice'], ['$inc' => ['seq' => 1]],
    new FindAndModifyOptions(returnDocument: ReturnDocument::After, upsert: true));   // ['_id' => 'invoice', 'seq' => 8]

$totals = $mongo->aggregate('orders', [
    ['$match' => ['status' => 'paid']],
    ['$group' => ['_id' => '$customer', 'total' => ['$sum' => '$total']]],
], new AggregateOptions(maxTimeMs: 5_000));

$paid = $mongo->aggregate('orders', new Pipeline(            // the library's builder works too
    Stage::match(status: Query::eq('paid')),
    Stage::project(_id: 0, number: 1, total: 1),
));
```

A duplicate key throws DuplicateKeyException (6221); refusals inside
`insertMany()` or `bulkWrite()` throw BulkWriteFailedException (6223)
with what took effect and the refusals by position; a query past its
`maxTimeMs` throws OperationTimedOutException (6224). `runCommand()`
runs any database command the typed API lacks.

## Document transactions

```php
// illustrative — needs a MongoDB replica set
use KaririCode\NoSql\Contract\Document\DocumentClient;

$balance = $mongo->transaction(static function (DocumentClient $tx) use ($orderId, $amount): ?array {
    $tx->updateOne('accounts', ['_id' => 'cash'], ['$inc' => ['balance' => -$amount]]);
    $tx->insertOne('payments', ['order' => $orderId, 'amount' => $amount]);

    return $tx->findOne('accounts', ['_id' => 'cash']);
});
```

The work gets a client bound to the transaction's session: what it does
commits together or not at all. MongoDB's transient errors run the work
again, so it must be safe to repeat, and side effects outside the
database (mail, queues) go after `transaction()` returns. A commit
still unconfirmed after the retries throws TransactionException 6225:
it may or may not have been applied. Transactions need a replica set or
a sharded cluster (ADR-019).

## GridFS

```php
// illustrative — needs a MongoDB replica set
use KaririCode\NoSql\Document\GridFsBucket;

$invoices = new GridFsBucket($connection, 'invoices');
$id = $invoices->upload('2026-12.pdf', fopen($path, 'rb'), ['customer' => 42]);
$invoices->download($id, fopen('php://output', 'wb'));
$invoices->find(['metadata.customer' => 42]);   // the file documents: filename, length, uploadDate, metadata
$invoices->delete($id);                          // FileNotFoundException 6227 when no file has that id
```

## MongoDB connections

```php
// illustrative — needs a MongoDB replica set
use KaririCode\NoSql\Connection\ConnectionRegistry;
use KaririCode\NoSql\Enum\ReadPreference;
use KaririCode\NoSql\ValueObject\WriteConcern;

$params = new DocumentConnectionParams(
    database: 'reports',
    hosts: ['cluster0.example.net'],
    srv: true,                                   // mongodb+srv://: the members come from DNS
    username: 'reports',
    password: $secret,
    tls: true,
    writeConcern: new WriteConcern(w: 'majority', journal: true, timeoutMs: 5_000),
    readPreference: ReadPreference::SecondaryPreferred,
);

$connections = new ConnectionRegistry(['reports' => new MongoDbConnection($params)]);
$reports = new MongoDocumentClient($connections->document('reports'));
$connections->healthCheck();                     // ['reports' => true] when the deployment answers a ping
```

| Setting | Default |
|---|---|
| Write concern | `majority`, within 10 seconds; `w: 0` refused |
| Read preference, read concern | primary; the server's |
| Server selection, connect, socket | 5, 10 and 30 seconds |
| Retryable writes and reads | on |
| Credentials | driver options, never in the connection string or in messages |
| TLS | off; when on, certificates and host names are always checked |

`connect()` sends a ping, so a wrong host, a refused password or a
failed TLS handshake fails while the application boots (6200).

## Events

```php
// illustrative — needs a Redis server
use KaririCode\NoSql\Event\CommandExecuted;
use KaririCode\NoSql\KeyValue\RedisKeyValueClient;

$redis = new RedisKeyValueClient($connection, prefix: 'shop:', events: $dispatcher);

$listeners->listen(CommandExecuted::class, static function (CommandExecuted $event) use ($logger): void {
    if ($event->durationMs > 50.0) {
        $logger->warning('Slow Redis command.', ['command' => $event->command, 'ms' => $event->durationMs]);
    }
});
```

`CommandFailed` adds the exception. Events name the command, never its
keys or values. MongoDocumentClient and GridFsBucket take the same
dispatcher (`events:`) and report one event per operation, named after
it (`insertOne`, `find`, `upload`), never with its filter or documents.

## Limits

- The Search family (Elasticsearch, OpenSearch) is not delivered: applications use the official clients until it is ([ADR-001](docs/adr/ADR-001-three-families-delivered-when-verifiable.md)).
- The Document family has no change streams, client-side field level encryption or `timeoutMS`; it is verified on MongoDB 9.0.9 as a one-node replica set, not on sharded clusters or older servers ([SPEC-001 §12](docs/spec/SPEC-001-nosql.md)).
- Redis Cluster is not supported: use the driver directly ([ADR-009](docs/adr/ADR-009-sentinel-kept-cluster-withdrawn.md)).
- With Sentinel, the master is discovered when a connection opens: after a failover, the next connection finds the new master ([ADR-009](docs/adr/ADR-009-sentinel-kept-cluster-withdrawn.md)).
- Neither driver's own prefix, serializer or reply parsing is used ([ADR-003](docs/adr/ADR-003-two-redis-drivers-one-connection-contract.md)).

## Errors

| Code | Exception | When |
|---|---|---|
| 6200 | ConnectionException | the store refused the connection, the credentials or the database; no MongoDB server was selected in time |
| 6201 | ConnectionException | the connection broke while a command ran; the store may or may not have run it |
| 6202 | ConnectionException | no Sentinel named a master |
| 6220 | CommandFailedException | MongoDB answered with an error (`$e->serverCode`, `$e->reply`), or the driver failed |
| 6221 | DuplicateKeyException | a write would repeat a value of a unique index |
| 6222 | WriteConcernException | the write took effect on the primary, but the members did not acknowledge it in time |
| 6223 | BulkWriteFailedException | operations of `insertMany()` or `bulkWrite()` were refused; `$e->result` counts what took effect |
| 6224 | OperationTimedOutException | a query ran past its time limit |
| 6225 | TransactionException | a commit was not confirmed after the retries |
| 6226 | ArgumentException | a name, document or option MongoDB would refuse, caught before sending |
| 6227 | FileNotFoundException | no GridFS file has that id |
| 6228 | UnexpectedReplyException | a MongoDB reply of a shape it should not have |
| 6260 | CommandFailedException | the server answered with an error (`$e->reply` holds its text) |
| 6261 | UnexpectedReplyException | a reply does not have the shape of its command |
| 6262 | TransactionException | a command failed inside EXEC; the others ran |
| 6263 | TransactionException | a watched key changed; nothing ran |
| 6264 | ArgumentException | an argument the command cannot take |
| 6265 | ArgumentException | DBSIZE or FLUSHDB under a prefix |
| 6370–6373 | ConfigurationException, ConnectionNotFoundException | parameters out of range, a missing driver, a registry name or kind |

Every exception implements `NoSqlException` and carries a `NoSqlCode`
in `$errorCode`; messages never hold values, keys, documents or
credentials. The driver's exception is always the previous one. An
error reply is named by its kind (`WRONGTYPE`); the server's text can
repeat keys and arguments, so it is only in `$e->reply`.

## Conformance

This revision declares KaririCode Specification 4.6.0, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record, measured on the CI run of the revision, is [QD-V460-COMPLIANCE](docs/quality/QD-V460-COMPLIANCE.md); the records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.6.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | NS 6200–6399 |

## Compatibility

The 63 public types tagged `@api` are covered: within 4.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.6 §32.3). Message texts, performance and cache or serialized formats are not part of the promise.

## Development

The quality gates run through KaririCode Devkit (`kcode` 1.8.0), with
the configs committed at the root; there is no QA tool in `require-dev`
(only predis/predis and mongodb/mongodb, which the suites run against),
no Docker and no Makefile. PhpRedisConnection's suite needs the redis
extension; the Document suite needs the mongodb extension and a MongoDB
replica set with test commands on, named by `NOSQL_MONGODB_HOSTS` and
`NOSQL_MONGODB_REPLICA_SET` (CONTRIBUTING.md); without them it is
skipped.

```bash
composer install     # the runtime and Predis, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # style, PHPStan, Psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan
composer sbom        # CycloneDX 1.5 to sbom.cdx.json
```

| Gate | Result |
|---|---|
| Tests | unit, integration and conformance suites; the Document suite against MongoDB 9.0.9 |
| Static analysis | PHPStan level max (strict and PHPUnit rules), Psalm error level 1 |
| Mutation testing | MSI recorded in [QD-V460](docs/quality/QD-V460-COMPLIANCE.md) |
| Complexity | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4, cognitive ≤ 15 |
| End to end | every command on Redis 7.0 through both drivers (HEXPIRE and HTTL, which need Redis 7.4, as the server's error), Sentinel, ACL users (QD-V433 §2); every Document operation, failure and retry on MongoDB 9.0.9, fail points included (QD-V460) |

[CONTRIBUTING.md](CONTRIBUTING.md) lists every gate; design decisions are
in [docs/adr](docs/adr), the specification in [docs/spec](docs/spec).

## Documentation

- [SPEC-001: kariricode/nosql 4.1.0](docs/spec/SPEC-001-nosql.md)
- [Architecture decision records](docs/adr) (19)
- [QD-V460-COMPLIANCE: kariricode/nosql](docs/quality/QD-V460-COMPLIANCE.md)
- [QD-V433-COMPLIANCE: kariricode/nosql 4.0.0](docs/quality/QD-V433-COMPLIANCE.md)

## Security

See [SECURITY.md](SECURITY.md) for the threat model and the ASVS 5.0
mapping, and SPEC-001 §10 for the fail-closed cases. TLS to MongoDB is
offered, with certificate checks always on; TLS to Redis, Redis Cluster
and subscriptions are not (SPEC-001 §12).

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
