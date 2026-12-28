# MongoDB document stores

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
