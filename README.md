# KaririCode NoSQL

[![CI](https://github.com/KaririCode-PHP/nosql/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/nosql/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/nosql)](https://packagist.org/packages/kariricode/nosql)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

Redis, Valkey, MongoDB, Elasticsearch and OpenSearch for PHP 8.4 through typed clients, with coded exceptions and PSR-14 events.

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
- [Search (Elasticsearch, OpenSearch)](#search-elasticsearch-opensearch)
- [Bulk requests, scans and counts](#bulk-requests-scans-and-counts)
- [Indexes, aliases and templates](#indexes-aliases-and-templates)
- [Search connections](#search-connections)
- [Events](#events)
- [Limits](#limits)
- [Errors](#errors)
- [Upgrading from 5.x](#upgrading-from-5x)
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
  without keys, values or documents (ADR-013).
- **Coded exceptions**: block NS 6200–6399 on kariricode/exception
  (ADR-006).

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
use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;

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
assert($redis->get('greeting') === 'hello');
```

In an application, use a real Redis connection instead:

```php
// illustrative — needs a Redis server
use KaririCode\NoSql\Core\Driver\KeyValue\PhpRedisConnection;
use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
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
use KaririCode\NoSql\Enum\ListPosition;
use KaririCode\NoSql\ValueObject\Limit;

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
use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;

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
use KaririCode\NoSql\Core\KeyValue\Command;
use KaririCode\NoSql\Core\KeyValue\Key;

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
use KaririCode\NoSql\Core\Connection\ConnectionRegistry;
use KaririCode\NoSql\Core\Driver\KeyValue\PhpRedisConnection;
use KaririCode\NoSql\Core\Driver\KeyValue\PredisConnection;
use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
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
use KaririCode\NoSql\Core\Document\MongoDocumentClient;
use KaririCode\NoSql\Core\Driver\Document\MongoDbConnection;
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
§11.1).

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
use KaririCode\NoSql\Core\Document\GridFsBucket;

$invoices = new GridFsBucket($connection, 'invoices');
$id = $invoices->upload('2026-12.pdf', fopen($path, 'rb'), ['customer' => 42]);
$invoices->download($id, fopen('php://output', 'wb'));
$invoices->find(['metadata.customer' => 42]);   // the file documents: filename, length, uploadDate, metadata
$invoices->delete($id);                          // FileNotFoundException 6227 when no file has that id
```

## MongoDB connections

```php
// illustrative — needs a MongoDB replica set
use KaririCode\NoSql\Core\Connection\ConnectionRegistry;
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

## Search (Elasticsearch, OpenSearch)

```php
// illustrative — needs Elasticsearch or OpenSearch
use KaririCode\NoSql\Core\Driver\Search\HttpSearchConnection;
use KaririCode\NoSql\Core\Search\RestSearchClient;
use KaririCode\NoSql\ValueObject\SearchConnectionParams;

$connection = new HttpSearchConnection(new SearchConnectionParams(
    hosts: ['https://search1.internal:9200', 'https://search2.internal:9200'],
    apiKey: $key,
));                                                           // HTTP through kariricode/service-client
$search = new RestSearchClient($connection);

$search->index('orders', ['number' => 1042, 'status' => 'open', 'note' => 'urgent order'], '1042');
$order = $search->get('orders', '1042');                     // StoredDocument: source, version, seqNo, primaryTerm; null when missing
$search->update('orders', '1042', ['status' => 'paid']);     // WriteResult::Updated; Noop when nothing changed

$result = $search->search('orders', [
    'query' => ['match' => ['note' => $text]],
    'aggs' => ['by_status' => ['terms' => ['field' => 'status']]],
    'size' => 20,
]);

foreach ($result->hits as $hit) {        // SearchHit: id, score, source, sort values, highlight
    // $hit->source['number'] …
}
// $result->total ($result->totalIsExact), $result->aggregations['by_status']['buckets']
```

The bodies are the query DSL as the APIs take it, arrays sent as JSON
objects; there is no builder (ADR-004). Searches send
`allow_partial_search_results=false`: a shard that fails fails the
search instead of dropping its hits, and a search past the `timeout` of
its body throws OperationTimedOutException (6303). Put input in `match`
or `simple_query_string`, not `query_string`, and keep `script` built
from constants, with values in its `params` (SPEC-001 §11.1).

A write can be conditional on the version it read:

```php
// illustrative — needs Elasticsearch or OpenSearch
use KaririCode\NoSql\Enum\Refresh;
use KaririCode\NoSql\Exception\VersionConflictException;
use KaririCode\NoSql\ValueObject\WriteOptions;

$stock = $search->get('stock', 'sku-1') ?? throw new LogicException('sku-1 has no stock record.');

try {
    $search->index('stock', ['left' => $stock->source['left'] - 1], 'sku-1',
        new WriteOptions(refresh: Refresh::WaitFor, ifSeqNo: $stock->seqNo, ifPrimaryTerm: $stock->primaryTerm));
} catch (VersionConflictException) {
    // 6301: another writer changed it since it was read; read again
}
```

## Bulk requests, scans and counts

```php
// illustrative — needs Elasticsearch or OpenSearch
use KaririCode\NoSql\Enum\Refresh;
use KaririCode\NoSql\Exception\SearchBulkFailedException;
use KaririCode\NoSql\ValueObject\SearchBulkAction;

try {
    $done = $search->bulk([
        SearchBulkAction::index('orders', ['number' => 1043, 'status' => 'open'], '1043'),
        SearchBulkAction::update('orders', '1042', ['status' => 'shipped']),
        SearchBulkAction::delete('orders', '1001'),
    ], Refresh::WaitFor);                       // SearchBulkResult: created, updated, deleted, notFound, ids by position
} catch (SearchBulkFailedException $e) {
    $e->failures;                               // [1 => 'document_missing_exception']: the failed actions by position
    $e->result;                                 // what took effect
}

foreach ($search->scan('orders', ['query' => ['term' => ['status' => 'open']]], pageSize: 500) as $hit) {
    // every hit, 500 at a time; the scroll is cleared when the loop ends, after a break too
}

$search->count('orders', ['term' => ['status' => 'open']]);                // the documents that match
$search->deleteByQuery('orders', ['range' => ['total' => ['lt' => 1]]]);   // the documents deleted
```

## Indexes, aliases and templates

```php
// illustrative — needs Elasticsearch or OpenSearch
use KaririCode\NoSql\ValueObject\AliasAction;

$search->putIndexTemplate('orders', [
    'index_patterns' => ['orders-*'],
    'template' => ['settings' => ['number_of_shards' => 1], 'mappings' => ['properties' => ['status' => ['type' => 'keyword']]]],
]);
$search->createIndex('orders-2026-12');                      // shaped by the template

$search->updateAliases([                                     // both actions apply together
    AliasAction::remove('orders-2026-11', 'orders'),
    AliasAction::add('orders-2026-12', 'orders'),
]);
$search->resolveAlias('orders');                             // ['orders-2026-12']

$search->deleteIndex('orders-2026-*');                       // ArgumentException 6306: one exact name, never a pattern
$search->request('GET', '/_cluster/health', ['wait_for_status' => 'yellow', 'timeout' => '5s']);   // any other API
```

An API that acts on one index, alias or template takes one exact name,
so a pattern never reaches `deleteIndex()`: OpenSearch would delete
every index that matches. Searches, scans, counts and `refresh()` take
names and patterns.

## Search connections

```php
// illustrative — needs Elasticsearch or OpenSearch
use KaririCode\NoSql\Core\Connection\ConnectionRegistry;
use KaririCode\ServiceClient\Core\Transport\HttpTransport;

$connections = new ConnectionRegistry([
    'search' => new HttpSearchConnection(
        new SearchConnectionParams(hosts: ['https://search.internal:9200'], username: 'app', password: $secret),
        new HttpTransport(defaultTimeoutSeconds: 10.0, maxResponseBytes: 64 * 1024 * 1024),
    ),
]);

$search = new RestSearchClient($connections->search('search'));
$connections->healthCheck();                                 // ['search' => true] when a host answers
```

| Setting | Behaviour |
|---|---|
| Hosts | base URLs, `http://127.0.0.1:9200` by default; GET, HEAD, searches, counts and mget pass to the next host when one does not answer; writes go to one host |
| Credentials | `username` and `password` (Basic) or `apiKey` (`ApiKey`), only in the Authorization header, never in a URL; https unless every host is the loopback |
| Time limit, size of an answer | the transport's: 30 seconds and 16 MiB with the default HttpTransport |
| TLS | the peer and its name are always verified, against the certificates PHP's OpenSSL trusts (`openssl.cafile`, `openssl.capath` or the system's store); a cluster with a private authority needs it there |

The HTTP goes through kariricode/service-client's HttpTransport, which
never follows a redirect and opens one connection per request; any
other service-client `Transport` can take its place. `connect()` reads
the cluster's root document, so a wrong host or refused credentials fail
while the application boots (6200). A write that gets no answer throws
6201: it may or may not have run, and it is never sent again.

## Events

```php
// illustrative — needs a Redis server
use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
use KaririCode\NoSql\Event\CommandExecuted;

$redis = new RedisKeyValueClient($connection, prefix: 'shop:', events: $dispatcher);

$listeners->listen(CommandExecuted::class, static function (CommandExecuted $event) use ($logger): void {
    if ($event->durationMs > 50.0) {
        $logger->warning('Slow Redis command.', ['command' => $event->command, 'ms' => $event->durationMs]);
    }
});
```

`CommandFailed` adds the exception. Events name the command, never its
keys or values. MongoDocumentClient, GridFsBucket and RestSearchClient
take the same dispatcher (`events:`) and report one event per
operation, named after it (`insertOne`, `find`, `upload`, `search`,
`bulk`; a scan's later pages are `scroll`), never with its filter,
query, ids or documents.

## Limits

- The Search family has no point-in-time searches, node sniffing or retries with backoff, and scans use scroll; each request opens its own connection; it is verified on Elasticsearch 9.6.0 and OpenSearch 3.10.1, one node each with security off ([ADR-020](docs/adr/ADR-020-search-family-over-the-shared-rest-apis.md), [ADR-021](docs/adr/ADR-021-search-connection-over-service-client.md), [SPEC-001 §13](docs/spec/SPEC-001-nosql.md)).
- The Document family has no change streams, client-side field level encryption or `timeoutMS`; it is verified on MongoDB 9.0.9 as a one-node replica set, not on sharded clusters or older servers ([SPEC-001 §13](docs/spec/SPEC-001-nosql.md)).
- Redis Cluster is not supported: use the driver directly ([ADR-009](docs/adr/ADR-009-sentinel-kept-cluster-withdrawn.md)).
- With Sentinel, the master is discovered when a connection opens: after a failover, the next connection finds the new master ([ADR-009](docs/adr/ADR-009-sentinel-kept-cluster-withdrawn.md)).
- Neither driver's own prefix, serializer or reply parsing is used ([ADR-003](docs/adr/ADR-003-two-redis-drivers-one-connection-contract.md)).

## Errors

Each code of block 6200–6399 (prefix NS) has its own final class on a
kariricode/exception family base, built only by its named constructors,
one per rule; every exception implements `NoSqlException` and carries its
`NoSqlCode` in `$errorCode` ([ADR-006](docs/adr/ADR-006-coded-exceptions.md),
[ADR-022](docs/adr/ADR-022-one-class-per-failure.md)). The interfaces
`ConnectionException`, `CommandFailedException`, `ArgumentException`,
`TransactionException`, `OperationTimedOutException`,
`UnexpectedReplyException` and `ConfigurationException` take the failures
of their codes, so one `catch` still takes them all.

| Code | Class | Interface | Family | Named constructors |
|---|---|---|---|---|
| 6200 | `ConnectionFailedException` | `ConnectionException` | Runtime | `toKeyValueStore()`, `toSearchCluster()`, `searchUnreachable()`, `credentialsRefused()`, `toDocumentStore()`, `documentUnreachable()` |
| 6201 | `ConnectionLostException` | `ConnectionException` | Runtime | `whileRunning()`, `searchWrite()`, `documentCommand()` |
| 6202 | `MasterNotResolvedException` | `ConnectionException` | Runtime | `bySentinels()` |
| 6220 | `DocumentCommandFailedException` | `CommandFailedException` | Runtime | `serverError()`, `driverError()` |
| 6221 | `DuplicateKeyException` | — | Conflict | `forCommand()` |
| 6222 | `WriteConcernException` | — | Runtime | `forCommand()` |
| 6223 | `BulkWriteFailedException` | — | Runtime | `forFailures()` |
| 6224 | `DocumentTimedOutException` | `OperationTimedOutException` | DeadlineExceeded | `forCommand()` |
| 6225 | `TransactionCommitUnknownException` | `TransactionException` | Runtime | `afterRetries()` |
| 6226 | `InvalidDocumentArgumentException` | `ArgumentException` | Validation | `timeLimitBelowOneMillisecond()`, `negativeLimitOrSkip()`, `emptyHint()`, `indexName()`, `negativeExpiry()`, `noDocuments()`, `pipelineNotStages()`, `afterOrUpsertOnDelete()`, `indexWithoutKeys()`, `indexNotDroppable()`, `commandWithoutName()`, `nestedTransaction()`, `noBulkOperations()`, `notABulkOperation()`, `notAStream()`, `collectionName()`, `fieldPath()`, `bucketName()`, `refusedByLibrary()` |
| 6227 | `FileNotFoundException` | — | NotFound | `inBucket()` |
| 6228 | `UnexpectedDocumentReplyException` | `UnexpectedReplyException` | Runtime | `forCommand()` |
| 6260 | `KeyValueCommandFailedException` | `CommandFailedException` | Runtime | `errorReply()` |
| 6261 | `UnexpectedKeyValueReplyException` | `UnexpectedReplyException` | Runtime | `forCommand()` |
| 6262 | `TransactionFailedException` | `TransactionException` | Runtime | `queuedCommandFailed()` |
| 6263 | `TransactionAbortedException` | `TransactionException` | Runtime | `watchedKeyChanged()` |
| 6264 | `InvalidCommandArgumentException` | `ArgumentException` | Validation | `negativeMaxLength()`, `countBelowOne()`, `negativeBlock()`, `negativeOffset()`, `commandName()`, `argumentsNotAList()`, `notANumber()`, `unsupportedArgument()`, `negativeMinIdleTime()`, `scriptSha1()`, `infoSection()`, `emptyTransaction()`, `negativeTimeout()`, `noKeys()`, `noFields()`, `noValues()`, `noMembers()`, `noIds()`, `noSha1s()`, `noPairs()`, `noStreams()`, `weightPerKey()`, `ttlBelowOneSecond()`, `scoreBound()` |
| 6265 | `RefusedUnderPrefixException` | `ArgumentException` | Validation | `forCommand()` |
| 6300 | `SearchRequestFailedException` | `CommandFailedException` | Runtime | `serverError()` |
| 6301 | `VersionConflictException` | — | Conflict | `forRequest()` |
| 6302 | `SearchBulkFailedException` | — | Runtime | `forFailures()` |
| 6303 | `SearchTimedOutException` | `OperationTimedOutException` | DeadlineExceeded | `forRequest()` |
| 6304 | `RejectedException` | — | ResourceExhausted | `forRequest()` |
| 6305 | `IndexNotFoundException` | — | NotFound | `forRequest()` |
| 6306 | `InvalidSearchArgumentException` | `ArgumentException` | Validation | `refusedByTransport()`, `seqNoWithoutPrimaryTerm()`, `invalidSeqNoOrPrimaryTerm()`, `requestMethod()`, `requestPath()`, `requestContentType()`, `requestOperation()`, `safeOnlyForPost()`, `queryParameterNotString()`, `indexName()`, `documentId()`, `target()`, `noIds()`, `noBulkActions()`, `notABulkAction()`, `bodyNotAnObject()`, `bodyNotEncodable()`, `pageSize()`, `emptyQuery()`, `noAliasActions()`, `notAnAliasAction()`, `docAsUpsertOutsideUpdate()`, `sequenceNumberOnCreate()`, `documentNotAnObject()` |
| 6307 | `UnexpectedSearchReplyException` | `UnexpectedReplyException` | Runtime | `forRequest()`, `atField()` |
| 6370 | `InvalidOptionException` | `ConfigurationException` | Configuration | `noSentinels()`, `sentinelAddress()`, `sentinelService()`, `sentinelUsername()`, `unacknowledgedWrite()`, `writeConcernTag()`, `negativeWriteTimeout()`, `connectionStringRefused()`, `tlsCaFile()`, `noDocumentHosts()`, `documentHost()`, `oneHostForSrvOrDirect()`, `directConnectionWithSrv()`, `databaseName()`, `authSource()`, `replicaSet()`, `documentUsername()`, `appName()`, `secondsNotPositive()`, `noSearchHosts()`, `credentialsOverHttp()`, `searchHostUrl()`, `searchHostName()`, `apiKeyWithUsername()`, `searchUsername()`, `passwordWithoutUsername()`, `apiKeyEncoding()`, `keyValueHost()`, `port()`, `negativeDatabase()`, `keyValueUsername()`, `connectionNames()`, `keyPrefix()` |
| 6371 | `DriverUnavailableException` | `ConfigurationException` | Configuration | `phpRedis()`, `predis()`, `mongoDb()` |
| 6372 | `ConnectionNotFoundException` | — | NotFound | `forName()` |
| 6373 | `WrongConnectionTypeException` | `ConfigurationException` | Configuration | `notAConnection()`, `notKeyValue()`, `notDocument()`, `notSearch()` |

Messages never hold values, keys, documents or credentials. The driver's
exception is always the previous one. An error reply is named by its kind
(`$e->kind`, such as `WRONGTYPE`), a MongoDB error by its code and name
(`$e->serverCode`, `$e->codeName`), a search error by its status and type
(`$e->serverCode`, `$e->errorType`); the server's text can repeat keys, ids
and arguments, so it is only in `$e->reply`. An unexpected reply keeps the
shape it should have had as a `ReplyShape` in `$e->expected`. What else
varies is typed data on the failure: `$command`, `$option`, `$endpoint`,
`$result` and `$failures` of a bulk request, `$retryAfterSeconds` of a
rejected one.

## Upgrading from 5.x

6.0.0 gives each failure its own final class (ADR-022). The codes keep
their values.

| 5.x | 6.0 |
|---|---|
| `ConnectionException::connectionFailed()`, `searchConnectionFailed()`, `searchUnreachable()`, `searchRefused()`, `documentConnectionFailed()`, `documentUnreachable()` | `ConnectionFailedException::toKeyValueStore()`, `toSearchCluster()`, `searchUnreachable()`, `credentialsRefused()`, `toDocumentStore()`, `documentUnreachable()` |
| `ConnectionException::connectionLost()`, `searchConnectionLost()`, `documentConnectionLost()` | `ConnectionLostException::whileRunning()`, `searchWrite()`, `documentCommand()` |
| `ConnectionException::masterNotResolved()` | `MasterNotResolvedException::bySentinels()` |
| `CommandFailedException::forReply()` | `KeyValueCommandFailedException::errorReply()`, with `$kind` |
| `CommandFailedException::forServerError()`, `forDriverError()` | `DocumentCommandFailedException::serverError()`, `driverError()`, with `$codeName` |
| `CommandFailedException::forSearchError()` | `SearchRequestFailedException::serverError()` |
| `ArgumentException::invalid($command, $rule)` | the 24 rules of `InvalidCommandArgumentException`, such as `noKeys($command)` |
| `ArgumentException::invalidDocument($command, $rule)` | the 19 rules of `InvalidDocumentArgumentException`, such as `collectionName($command)` |
| `ArgumentException::invalidSearch($command, $rule)` | the 24 rules of `InvalidSearchArgumentException`, such as `indexName($command)` |
| `ArgumentException::refusedUnderPrefix()` | `RefusedUnderPrefixException::forCommand()` |
| `ConfigurationException::invalidOption($option, $rule)` | the 33 rules of `InvalidOptionException`, such as `port()` |
| `ConfigurationException::driverUnavailable($driver, $requirement)` | `DriverUnavailableException::phpRedis()`, `predis()`, `mongoDb()` |
| `ConfigurationException::wrongConnectionType($name, $expected, $actual)` | `WrongConnectionTypeException::notAConnection()`, `notKeyValue()`, `notDocument()`, `notSearch()` |
| `UnexpectedReplyException::forCommand()`, `forDocument()`, `forSearch()` | `UnexpectedKeyValueReplyException::forCommand()`, `UnexpectedDocumentReplyException::forCommand()`, `UnexpectedSearchReplyException::forRequest()` and `atField()`, with a `ReplyShape` |
| `OperationTimedOutException::forCommand()`, `forSearch()` | `DocumentTimedOutException::forCommand()`, `SearchTimedOutException::forRequest()` |
| `TransactionException::commitUnknown()`, `commandFailed()`, `aborted()` | `TransactionCommitUnknownException::afterRetries()`, `TransactionFailedException::queuedCommandFailed()`, `TransactionAbortedException::watchedKeyChanged()` |

- The interfaces keep the 5.x names, so a `catch` of them keeps working;
  `CommandFailedException` still exposes `$command` and `$reply`, and
  `OperationTimedOutException` `$command`. Read `$serverCode` and
  `$errorType` on the classes.
- An unexpected reply (6228, 6261, 6307) is a Runtime failure, no longer a
  Protocol one: a `catch` of `KaririCode\Contract\Exception\Protocol` no
  longer takes it.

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

## Development

The quality gates run through KaririCode Devkit (`kcode` 1.14.0, verified by signed tag, source commit, SHA-256 and attestation), with
the configs committed at the root; there is no QA tool in `require-dev`
(only predis/predis and mongodb/mongodb, which the suites run against),
no Docker and no Makefile. PhpRedisConnection's suite needs the redis
extension; the Document suite needs the mongodb extension and a MongoDB
replica set with test commands on, named by `NOSQL_MONGODB_HOSTS` and
`NOSQL_MONGODB_REPLICA_SET`; the Search suite needs Elasticsearch and
OpenSearch, named by `NOSQL_ELASTICSEARCH_URL` and
`NOSQL_OPENSEARCH_URL` (CONTRIBUTING.md). A suite whose server is not
named is skipped.

```bash
composer install     # the runtime and Predis, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # style, PHPStan, Psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan
composer sbom        # CycloneDX 1.5 to sbom.cdx.json
composer perf-cachegrind  # the instruction lanes of §13.4, under Valgrind
```

| Gate | Result |
|---|---|
| Tests | unit, integration and conformance suites; the Document suite against MongoDB 9.0.9; the Search suite against Elasticsearch 9.6.0 and OpenSearch 3.10.1 |
| Static analysis | PHPStan level max (strict and PHPUnit rules), Psalm error level 1 |
| Mutation testing | MSI recorded by measured revision in [QD-V4103](docs/quality/QD-V4103-COMPLIANCE.md) |
| Instruction counts | the lanes `nosql-keyvalue` and `nosql-search`, within 1% of their baseline (§13.4, [ADR-023](docs/adr/ADR-023-instruction-lanes.md)) |
| Complexity | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4, cognitive ≤ 15 |
| End to end | every command on Redis 7.0 through both drivers (HEXPIRE and HTTL, which need Redis 7.4, as the server's error), Sentinel, ACL users (QD-V433 §2); every Document operation, failure and retry on MongoDB 9.0.9, fail points included; every Search operation and failure on Elasticsearch 9.6.0 and OpenSearch 3.10.1 (QD-V460) |

[CONTRIBUTING.md](CONTRIBUTING.md) lists every gate; design decisions are
in [docs/adr](docs/adr), the specification in [docs/spec](docs/spec).

## Documentation

- [SPEC-001: kariricode/nosql 6.0.0](docs/spec/SPEC-001-nosql.md)
- [Architecture decision records](docs/adr) (23)
- [QD-V4103-COMPLIANCE: 6.0.2 verification record](docs/quality/QD-V4103-COMPLIANCE.md)
- [QD-V480-COMPLIANCE: kariricode/nosql](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/nosql](docs/quality/QD-V460-COMPLIANCE.md)
- [QD-V433-COMPLIANCE: kariricode/nosql 4.0.0](docs/quality/QD-V433-COMPLIANCE.md)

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
