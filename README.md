# KaririCode NoSQL

[![CI](https://github.com/KaririCode-PHP/nosql/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/nosql/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/nosql)](https://packagist.org/packages/kariricode/nosql)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)

Redis and Valkey through one typed client on phpredis or Predis, with streams, scripts, transactions and Sentinel.

Redis, Valkey and other stores that speak the Redis protocol, for PHP 8.4,
through one typed client. Every command is built by the client and sent through
phpredis or Predis exactly as written, so both drivers apply the same key
prefix, take the same values and return the same results. Error replies throw
coded exceptions instead of turning into `false` or `0`; arguments Redis would
reject fail before they are sent. Transactions report a watched key that changed
and a command that failed inside EXEC; Sentinel finds the master; PSR-14 events
report every command.

The package's design has three families: Key-Value, Document (MongoDB)
and Search (Elasticsearch, OpenSearch). This release ships the
Key-Value family; the other two follow, each once it has been verified
against its server (ADR-001).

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
- **Events**: `CommandExecuted` and `CommandFailed` through PSR-14,
  without keys or values (ADR-013).
- **Coded exceptions**: block NS 6200–6399 on kariricode/exception
  (ADR-006).

## Requirements

- PHP ^8.4
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.12
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^2.0.3
- [psr/event-dispatcher](https://packagist.org/packages/psr/event-dispatcher)
  ^1.0

## Installation

```bash
composer require kariricode/nosql
```

Then one of the drivers: the redis extension (phpredis 6.1 or later),
or `composer require predis/predis` (3.0 or later). PHP 8.4 or later.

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
keys or values.

## Limits

- Only the key-value family (Redis) is delivered: MongoDB and Elasticsearch applications use their official clients until those families are released ([ADR-001](docs/adr/ADR-001-three-families-delivered-when-verifiable.md)).
- Redis Cluster is not supported: use the driver directly ([ADR-009](docs/adr/ADR-009-sentinel-kept-cluster-withdrawn.md)).
- With Sentinel, the master is discovered when a connection opens: after a failover, the next connection finds the new master ([ADR-009](docs/adr/ADR-009-sentinel-kept-cluster-withdrawn.md)).
- Neither driver's own prefix, serializer or reply parsing is used ([ADR-003](docs/adr/ADR-003-two-redis-drivers-one-connection-contract.md)).

## Errors

| Code | Exception | When |
|---|---|---|
| 6200 | ConnectionException | the store refused the connection, the credentials or the database |
| 6201 | ConnectionException | the connection broke while a command ran; the store may or may not have run it |
| 6202 | ConnectionException | no Sentinel named a master |
| 6260 | CommandFailedException | the server answered with an error (`$e->reply` holds its text) |
| 6261 | UnexpectedReplyException | a reply does not have the shape of its command |
| 6262 | TransactionException | a command failed inside EXEC; the others ran |
| 6263 | TransactionException | a watched key changed; nothing ran |
| 6264 | ArgumentException | an argument the command cannot take |
| 6265 | ArgumentException | DBSIZE or FLUSHDB under a prefix |
| 6370–6373 | ConfigurationException, ConnectionNotFoundException | parameters out of range, a missing driver, a registry name or kind |

Every exception implements `NoSqlException` and carries a `NoSqlCode`
in `$errorCode`; messages never hold values, keys or credentials. An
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

The 41 public types tagged `@api` are covered: within 4.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.6 §32.3). Message texts, performance and cache or serialized formats are not part of the promise.

## Development

The quality gates run through KaririCode Devkit (`kcode` 1.8.0), with
the configs committed at the root; there is no QA tool in `require-dev`
(only predis/predis, which the suites run against), no Docker and no
Makefile. PhpRedisConnection's suite needs the redis extension.

```bash
composer install     # the runtime and Predis, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # style, PHPStan, Psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan
composer sbom        # CycloneDX 1.5 to sbom.cdx.json
```

| Gate | Result |
|---|---|
| Tests | unit, integration and conformance suites; no server needed |
| Static analysis | PHPStan level max (strict and PHPUnit rules), Psalm error level 1 |
| Mutation testing | MSI recorded in [QD-V460](docs/quality/QD-V460-COMPLIANCE.md) |
| Complexity | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4, cognitive ≤ 15 |
| End to end | every command on Redis 7.0 through both drivers (HEXPIRE and HTTL, which need Redis 7.4, as the server's error), Sentinel, ACL users (QD-V433 §2) |

[CONTRIBUTING.md](CONTRIBUTING.md) lists every gate; design decisions are
in [docs/adr](docs/adr), the specification in [docs/spec](docs/spec).

## Documentation

- [SPEC-001: kariricode/nosql 4.0.0](docs/spec/SPEC-001-nosql.md)
- [Architecture decision records](docs/adr) (16)
- [QD-V460-COMPLIANCE: kariricode/nosql](docs/quality/QD-V460-COMPLIANCE.md)
- [QD-V433-COMPLIANCE: kariricode/nosql 4.0.0](docs/quality/QD-V433-COMPLIANCE.md)

## Security

See [SECURITY.md](SECURITY.md) for the threat model and the ASVS 5.0
mapping, and SPEC-001 §9 for the fail-closed cases. TLS to the store,
Redis Cluster and subscriptions are not offered in this release
(SPEC-001 §11).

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
