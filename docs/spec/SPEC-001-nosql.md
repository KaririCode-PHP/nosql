# SPEC-001: kariricode/nosql 4.0.0

- **Status:** Stable for the Key-Value family; the Document and Search families are planned (§11)
- **Version:** 4.0.0
- **Date:** 2026-12-06 (the 4.0.0 tarball: 2026-03-08, never released)
- **Standards:** KaririCode Spec V4.3.3; ARFA 1.3 level 1; OWASP ASVS 5.0 level 2 target
- **Error codes:** NS 6200–6399 (kariricode/exception CODE-BLOCKS.md)

## 1. Purpose

kariricode/nosql is the non-relational counterpart of kariricode/database:
the connections and clients through which KaririCode applications use
stores that are not SQL. Its design has three families with their own
contracts (ADR-001): Key-Value (Redis, Valkey and other stores that speak
the Redis protocol), Document (MongoDB) and Search (Elasticsearch,
OpenSearch). 4.0.0 ships the shared core and the Key-Value family; each
other family is released when it can be verified against its server.

The package depends on kariricode/contract, kariricode/exception and
PSR-14 (`psr/event-dispatcher`). The Redis drivers are optional: ext-redis
(phpredis 6.1 or later) for PhpRedisConnection, predis/predis 3 for
PredisConnection.

## 2. Components

| Component | Role |
|---|---|
| `Contract\NoSqlConnection` | Lifecycle every store connection shares: `connect()`, `disconnect()`, `isConnected()`, `ping()` (never throws) |
| `Contract\KeyValue\RedisConnection` | Sends one command of the Redis protocol, returns the reply normalised (§4) |
| `Contract\KeyValue\*Commands` | The command groups: keys, strings, hashes, lists, sets, sorted sets, streams, scripts, server |
| `Contract\KeyValue\KeyValueClient` | All groups, plus `publish()`, `watch()`, `unwatch()`, `transaction()`, `execute()` |
| `KeyValue\RedisKeyValueClient` | The only client implementation: builds, prefixes, sends, decodes, reports events |
| `KeyValue\Command`, `KeyValue\Key` | A command in protocol order; Key marks the arguments the prefix applies to |
| `KeyValue\Replies` | One decoder per reply type of the Redis command reference |
| `Driver\KeyValue\PhpRedisConnection` | RedisConnection over phpredis `rawcommand()` |
| `Driver\KeyValue\PredisConnection` | RedisConnection over Predis `RawCommand` |
| `Connection\ConnectionRegistry` | The application's named connections, typed access, health check, shutdown |
| `ValueObject\KeyValueConnectionParams`, `SentinelConfig` | Address, database, credentials, timeouts, persistence, Sentinel discovery |
| `ValueObject\Limit`, `StreamTrim`, `Consumer`, `StreamReadOptions`, `PendingRange` | Options Redis takes together |
| `ValueObject\PendingEntry`, `StreamInfo` | Decoded XPENDING lines and XINFO STREAM |
| `Enum\ListPosition`, `Enum\Aggregate` | Redis keywords as enums (E-003) |
| `Event\CommandExecuted`, `Event\CommandFailed` | PSR-14 events, one per command sent |
| `Exception\*` | Coded exceptions (§5) |

## 3. Key-Value Family

### 3.1 Commands

| Group | Commands |
|---|---|
| Keys | DEL, EXISTS, EXPIRE, TTL, PTTL, SCAN |
| Strings | GET, SET (EX), SET NX (EX), GETDEL, MGET, MSET, INCR, INCRBY, INCRBYFLOAT, DECR, DECRBY, APPEND, STRLEN, GETRANGE, SETRANGE |
| Hashes | HGET, HSET, HSETNX, HGETALL, HMGET, HDEL, HEXISTS, HINCRBY, HINCRBYFLOAT, HKEYS, HVALS, HLEN, HEXPIRE, HTTL (Redis 7.4, Valkey 9.0), HSCAN |
| Lists | LPUSH, RPUSH, LPOP, RPOP, LRANGE, LLEN, LINDEX, LINSERT, LREM, LSET, LTRIM, BLPOP, BRPOP |
| Sets | SADD, SREM, SMEMBERS, SISMEMBER, SCARD, SDIFF, SINTER, SUNION, SPOP, SRANDMEMBER, SSCAN |
| Sorted sets | ZADD, ZREM, ZSCORE, ZINCRBY, ZCARD, ZCOUNT, ZRANK, ZREVRANK, ZRANGE (WITHSCORES), ZREVRANGE (WITHSCORES), ZRANGEBYSCORE, ZREVRANGEBYSCORE, ZPOPMIN, ZPOPMAX, ZUNIONSTORE, ZINTERSTORE, ZSCAN |
| Streams | XADD, XLEN, XRANGE, XREVRANGE, XREAD, XGROUP CREATE/DESTROY, XREADGROUP, XACK, XPENDING, XCLAIM, XTRIM, XINFO STREAM |
| Scripts | EVAL, EVALSHA, SCRIPT LOAD, SCRIPT EXISTS |
| Server | PING, INFO, DBSIZE, FLUSHDB, TIME |
| Others | PUBLISH, WATCH, UNWATCH, MULTI/EXEC/DISCARD (`transaction()`), any command (`execute()`) |

### 3.2 Types

Values, fields and members are strings (ADR-014); counters `int`;
INCRBYFLOAT, HINCRBYFLOAT, ZINCRBY and scores `float`, `INF` and `-INF`
included; flags `bool`; maps PHP arrays keyed by field or member. A
field or member named by a decimal integer comes back as an integer key,
as in any PHP array, so maps are typed `array<array-key, …>`. Commands
whose reply depends on a flag have one method per shape (`zRange()`,
`zRangeWithScores()`); `sPop()`, `sRandMember()` and the pops of sorted
sets always return lists or maps. The SCAN family returns generators
that fetch pages as the loop asks for them.

### 3.3 Prefix

The client's prefix (at most 256 bytes, no spaces or control characters)
goes in front of every key, Lua KEYS entry and channel, and is stripped
from keys in replies; a key outside it is an unexpected reply. SCAN
matches the prefix literally (its glob characters escaped). DBSIZE and
FLUSHDB are refused under a prefix (6265). Clients with different
prefixes may share a connection (ADR-015).

### 3.4 Transactions

`transaction()` sends MULTI, the commands, EXEC: a refused command
triggers DISCARD and its own exception; a failure inside EXEC throws
6262 (the other commands ran); a nil EXEC throws 6263 (a watched key
changed; nothing ran). Replies come back in the connection's shape
(ADR-016).

### 3.5 Arguments checked before sending

| Rule | Commands |
|---|---|
| At least one key, value, field, member, id or pair | DEL, EXISTS, MGET, MSET, HSET (many), HMGET, HDEL, HEXPIRE, HTTL, LPUSH, RPUSH, BLPOP, BRPOP, SADD, SREM, SDIFF, SINTER, SUNION, ZADD, ZREM, ZUNIONSTORE, ZINTERSTORE, XADD, XREAD, XREADGROUP, XACK, XCLAIM, SCRIPT EXISTS, WATCH, MULTI |
| Expiry of at least 1 second | SET, SET NX |
| Count of at least 1 | SCAN, HSCAN, SSCAN, ZSCAN, SPOP, ZPOPMIN, ZPOPMAX, XRANGE, XREVRANGE, XREAD, StreamReadOptions, PendingRange |
| Not negative | SETRANGE offset, Limit offset, StreamTrim length, blocking timeouts and waits, XCLAIM idle time |
| Score bounds in Redis syntax (`-inf`, `+inf`, a number, `(` to exclude) | ZCOUNT, ZRANGEBYSCORE, ZREVRANGEBYSCORE |
| One weight per source key | ZUNIONSTORE, ZINTERSTORE |
| A SHA1 of 40 hexadecimal digits | EVALSHA |
| No NaN; arguments a list of strings, integers, floats and Key values; a command name of letters, digits, `_` and `-` | every Command |
| An INFO section of letters, digits and `_` | INFO |

## 4. Connections

`RedisConnection::execute()` returns `true` for a status, `null` for nil,
an `int`, a `string`, or a list of these, and throws CommandFailedException
for an error reply at any depth, UnexpectedReplyException for anything
else (ADR-003). Connections open on first use; `connect()` opens ahead
of time.

| | PhpRedisConnection | PredisConnection |
|---|---|---|
| Send | `rawcommand()` | `executeCommand(new RawCommand(...))` |
| nil | false → null; `OPT_NULL_MULTIBULK_AS_NULL` for arrays | null |
| Error reply | false and `getLastError()`, or a RedisException on a healthy connection → CommandFailedException | ServerException, or an error response inside EXEC → CommandFailedException |
| Broken connection | RedisException on a closed socket → ConnectionException 6201; reopened on the next command | any other Predis exception → 6201; reopened on the next command |
| Credentials | `auth()` with a password or `[username, password]` | `username`, `password` parameters, sent on connect |
| Persistent | `pconnect()` with id `kariricode-nosql:{database}:{username}` | `persistent` parameter with the same id |
| Sentinel | `SENTINEL get-master-addr-by-name` through `rawcommand()` on each Sentinel in turn | the same command through a Predis client per Sentinel |

ConnectionRegistry holds named connections (names of letters, digits,
`.`, `_`, `-`, not only digits), returns them typed (`keyValue()`),
checks their health (`healthCheck()`: name → PING answered) and closes
them (`disconnectAll()`). It is immutable.

## 5. Error Codes: NS 6200–6399

| Code | Case | Exception (family) |
|---|---|---|
| 6200 | ConnectionFailed | ConnectionException (Runtime) |
| 6201 | ConnectionLost | ConnectionException (Runtime) |
| 6202 | MasterNotResolved | ConnectionException (Runtime) |
| 6220–6259 | kept for the Document family | — |
| 6260 | CommandFailed | CommandFailedException (Runtime) |
| 6261 | UnexpectedReply | UnexpectedReplyException (Protocol) |
| 6262 | TransactionFailed | TransactionException (Runtime) |
| 6263 | TransactionAborted | TransactionException (Runtime) |
| 6264 | InvalidArgument | ArgumentException (Validation) |
| 6265 | RefusedUnderPrefix | ArgumentException (Validation) |
| 6300–6349 | kept for the Search family | — |
| 6350–6369 | not used (the tarball's serializers, ADR-014) | — |
| 6370 | InvalidOption | ConfigurationException (Configuration) |
| 6371 | DriverUnavailable | ConfigurationException (Configuration) |
| 6372 | ConnectionNotRegistered | ConnectionNotFoundException (NotFound) |
| 6373 | WrongConnectionType | ConfigurationException (Configuration) |

Messages start with `[NS_NNNN]` and name commands, endpoints, options,
types and sizes; they never carry values, keys or credentials (ADR-006,
Spec V4.3.3 E-047). An error reply is named by its kind, the reply's
first word when it is an upper-case code (`WRONGTYPE`); the server's
text can repeat keys and arguments (the first arguments of a command it
does not know, the key of a NOGROUP reply), so it stays in
`CommandFailedException::$reply`.

## 6. Events

With a PSR-14 dispatcher, RedisKeyValueClient dispatches CommandExecuted
(command, milliseconds) after each answered command and CommandFailed
(command, milliseconds, exception) before a failure reaches the caller.
A transaction reports MULTI, each command and EXEC (ADR-013).

## 7. ARFA 1.3

Level 1 (structural). Concrete classes are final; values, the client and
the registry are `final readonly`; the only mutable state is each
driver's open client (checked by the conformance suite). No duck typing,
no `object` parameters, no getters without logic, named arguments at
call sites of three or more (Spec V4.3.3 §30), at most four parameters
per method (§13).

### 7.1 Backed enums (E-003)

`NoSqlCode` (read by kariricode/exception's ErrorCode), `ListPosition`
and `Aggregate` (their values are the Redis keywords sent as they are).

## 8. Ecosystem

| Package | Relation |
|---|---|
| kariricode/contract ^2.12 | exception families |
| kariricode/exception ^2.0.2 | code table, family bases |
| psr/event-dispatcher ^1.0 | events |
| ext-redis, predis/predis ^3.0 | suggested drivers |
| kariricode/queue, kariricode/cache, kariricode/tenancy | may use the Key-Value family (streams, strings, prefixes) |

## 9. Security

### 9.1 Injection

Commands go as separate, length-prefixed bulk strings; no value is
parsed by the server as a command, so values need no escaping (OWASP
ASVS 5.0 V1.2.4). SCAN's MATCH pattern escapes the prefix's glob
characters. Lua scripts are code: their source must come from the
application, never from input (CWE-94, V1.3.2); keys reach them through
KEYS, under the prefix.

### 9.2 Isolation

The prefix scopes every key and channel, on both drivers (V8.4.1);
DBSIZE and FLUSHDB are refused under a prefix. A Lua script can still
name keys outside the prefix in its body.

### 9.3 Credentials

Passwords are `#[\SensitiveParameter]`, masked in `__debugInfo()` and
never in messages; the endpoint (host and port) is. The server's error
text, which can repeat keys and arguments, is kept out of messages
(§5).

### 9.4 Fail closed

| Case | Behaviour |
|---|---|
| Error reply | CommandFailedException, never false or 0 |
| Reply of another shape | UnexpectedReplyException, never cast |
| Invalid argument | ArgumentException before sending |
| Watched key changed | TransactionException 6263 |
| Failure inside EXEC | TransactionException 6262 |
| Group exists | `xGroupCreate()` false; any other failure thrown |
| No Sentinel answers | ConnectionException 6202 |
| Unknown connection name | ConnectionNotFoundException 6372 |

The suites' `fail-closed` group holds these cases.

### 9.5 OWASP ASVS 5.0, level 2

| Control | Requirement |
|---|---|
| Arguments as bulk strings; prefix escaped in SCAN | V1.2.4 |
| Scripts from the application only (documented) | V1.3.2 |
| Prefix on every key; whole-database commands refused | V8.4.1 |
| No values or credentials in messages and dumps | V16.2.5 |
| Errors thrown, never turned into values | V16.5.3 |
| TLS to the store | V12.3.1: not offered in 4.0.0 (§11) |

## 10. Quality Gates

Spec V4.3.3 §29.1 through kcode 1.3.1 (ADR-011); the record is
`docs/quality/QD-V433-COMPLIANCE.md`.

## 11. Known Limitations

| # | Limitation | Until |
|---|---|---|
| L-1 | The Document (MongoDB) and Search (Elasticsearch, OpenSearch) families are not released | each family is verified against its server |
| L-2 | No Redis Cluster mode | per-command key routing is added |
| L-3 | No TLS (`rediss://`) | a later release adds TLS parameters |
| L-4 | No SUBSCRIBE/PSUBSCRIBE; PUBLISH only | a subscriber with its own connection is added |
| L-5 | Master discovery happens when a connection opens | — (by design, ADR-009) |
| L-6 | Events share no marker with kariricode/database | a shared marker exists in kariricode/contract |
| L-7 | `PredisConnection` needs psr/http-message 2: every Predis 3 release (3.0.0 to 3.8.0) accepts psr/http-message 1, but its stream connection then fails to load with a fatal error when it opens | Predis narrows its constraint or loads with psr/http-message 1 |
| L-8 | Verified end to end on Redis 7.0.15 only: Valkey is not tested, and HEXPIRE and HTTL (Redis 7.4, Valkey 9.0) are checked by the unit suites | a run against Redis 7.4 or later and Valkey |

## 12. Errata

### 12.1 4.0.0 against the 4.0.0 tarball (2026-12-06)

| # | Tarball | 4.0.0 |
|---|---|---|
| N-01 | Two clients over each driver's API | One client over the Redis protocol (ADR-012) |
| N-02 | Error replies cast to false and 0 on phpredis | CommandFailedException |
| N-03 | Streams unprefixed on Predis (raw commands skip its prefix) | The client prefixes every key |
| N-04 | `set(..., ttl: 0)` stored with no expiry | ArgumentException |
| N-05 | `lInsert('before')` inserted after the pivot on phpredis | ListPosition enum |
| N-06 | RedisStreamHelper swallowed every failure | `xGroupCreate()` false for BUSYGROUP only |
| N-07 | Sentinel through `new RedisSentinel($host, $port, $timeout)`, an ArgumentCountError on phpredis 6, swallowed | SENTINEL command over each driver |
| N-08 | Middleware that never saw a command; PrefixMiddleware throwing | PSR-14 events; prefix in the client |
| N-09 | Duck-typed bridges (cache, dataflow, observability) | Withdrawn |
| N-10 | Serializers unused by the package | Withdrawn (ADR-014) |
| N-11 | NoSqlConnectionManager mutable at run time | ConnectionRegistry, immutable |
| N-12 | `kariricode/contract ^4.0`, which does not exist | ^2.12 |
| N-13 | README codes (6230, 6233) unlike the code (6225) | NoSqlCode, checked against the registry |
| N-14 | DataStoreEvent "shared with kariricode/database" in another namespace | No marker until one exists in kariricode/contract |
| N-15 | A WATCH abort returned an empty list, as an empty transaction would; a command failing inside EXEC went unnoticed | TransactionException 6263 and 6262 (ADR-016) |
| N-16 | Messages interpolated driver text and document ids | The error kind in the message; the server's text only in `CommandFailedException::$reply` (Spec V4.3.3 E-047) |
| N-17 | `PhpRedisDriver::isConnected()` sent a PING on every call | The socket state is read |

## 13. References

- Redis protocol specification (RESP2); Redis command reference; Redis
  documentation: "Transactions", "Redis Streams", "High availability with
  Redis Sentinel", "Sentinel clients guidelines".
- phpredis 6 documentation; Predis 3 documentation.
- PSR-14; KaririCode Spec V4.3.3; ARFA 1.3; OWASP ASVS 5.0; CWE-94.
- Sadalage and Fowler, *NoSQL Distilled*, Addison-Wesley, 2012.
