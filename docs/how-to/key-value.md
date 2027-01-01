# Key-value stores

Connect to Redis or Valkey with a real driver:

```php
// illustrative — needs a Redis server
use KaririCode\NoSql\Core\Driver\KeyValue\PhpRedisConnection;
use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;

$connection = new PhpRedisConnection(new KeyValueConnectionParams(
    host: 'redis.internal',
    password: $secret,
    readTimeout: 10.0,                            // longer than the longest blocking wait, blPop() below
));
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
use KaririCode\NoSql\Exception\TransactionException;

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
    username: 'app',            // Redis 6 ACL user; needs a password
    password: $secret,
    timeout: 2.0,
    readTimeout: 10.0,          // longer than the longest blocking wait
    persistent: true,           // keeps the socket for the next request; phpredis needs Redis 6.2 or later
    sentinel: new SentinelConfig(['10.0.0.1:26379', '10.0.0.2:26379'], 'mymaster'),
    name: 'cache',              // one for each persistent connection of the process
);

$connections = new ConnectionRegistry([
    'cache' => new PhpRedisConnection($params),
    'queue' => new PredisConnection(new KeyValueConnectionParams(host: 'queue.internal')),
]);

$cache = new RedisKeyValueClient($connections->keyValue('cache'), prefix: 'cache:');
$ready = !in_array(false, $connections->healthCheck(), true);   // readiness probe
$connections->disconnectAll();
```

The password stays out of the messages, of dumps of the parameters and of
stack traces. Log the message of an exception, not a dump of it: an
exception of Predis holds the connection, password included. With a
Sentinel configuration, the connection asks each Sentinel in turn for the
master's address when it opens.

A connection that breaks, or that the server closed while it was idle (its
`timeout` setting), throws `ConnectionLostException` (6201) once; the next
command opens a new one, and with Sentinel finds the new master. A lost
connection takes its `watch()` along: start again from there. In a worker
that waits long between commands, call `ping()` before the first one: it
returns `false` when the connection is gone, and the next command then
opens another.

With `persistent: true`, a request can find the socket as one that ended
half-way left it (a fatal error, a time limit, `exit`). An open transaction
or an unread reply never reaches it: through phpredis the connection clears
the socket, through Predis it replaces it. Only a `watch()` can stay behind,
through a Predis before 3.9.0 or on a Redis before 6.2: the next
`transaction()` may then throw `TransactionAbortedException` (6263) once, and
runs when you repeat it.

With `persistent: true`, give each connection that the process holds a `name` of its
own. The name is part of what the drivers keep the socket by, so each connection has
one socket and finds it again in the next request. Two connections with the same
server, database, user and name can share a socket: through Predis from 3.1 on, and
through phpredis when `redis.pconnect.pooling_enabled` is off (it is on by default).
The second can then end the `watch()` of the first, whose `transaction()` runs although
the key has changed. Clients that only differ in their prefix can share one connection.

A `username` needs a `password`. Without one neither driver would sign in, and the
commands would run as the default user of the server. For a user that Redis holds with
`nopass`, give any text: the server accepts it.
