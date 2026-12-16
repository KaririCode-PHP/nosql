# SPEC-001: kariricode/nosql 4.1.0

- **Status:** Stable for the Key-Value and Document families; the Search family is planned (§12)
- **Version:** 4.1.0
- **Date:** 2026-12-16 (4.0.0: 2026-12-06; the 4.0.0 tarball: 2026-03-08, never released)
- **Standards:** KaririCode Specification 4.6.0; ARFA 1.3 level 1; OWASP ASVS 5.0 level 2 target
- **Error codes:** NS 6200–6399 (kariricode/exception CODE-BLOCKS.md)

## 1. Purpose

kariricode/nosql is the non-relational counterpart of kariricode/database:
the connections and clients through which KaririCode applications use
stores that are not SQL. Its design has three families with their own
contracts (ADR-001): Key-Value (Redis, Valkey and other stores that speak
the Redis protocol), Document (MongoDB) and Search (Elasticsearch,
OpenSearch). 4.0.0 shipped the shared core and the Key-Value family;
4.1.0 adds the Document family (ADR-017); the Search family is released
when it can be verified against its server.

The package depends on kariricode/contract, kariricode/exception and
PSR-14 (`psr/event-dispatcher`). The drivers are optional: ext-redis
(phpredis 6.1 or later) for PhpRedisConnection, predis/predis 3 for
PredisConnection, ext-mongodb 2.5 and mongodb/mongodb 2.5 or later for
MongoDbConnection.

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
| `Contract\Document\DocumentConnection` | A MongoDB deployment: the database every operation uses, sessions |
| `Contract\Document\DocumentClient` | The CRUD operations, indexes, collections, `runCommand()`, `transaction()` (§4) |
| `Document\MongoDocumentClient` | The only DocumentClient: checks names, calls mongodb/mongodb, maps failures, reports events |
| `Document\GridFsBucket` | Files in chunks: upload, download, delete, rename, find |
| `Document\Failures`, `Operations`, `Names`, `Settings` | Internal: the failure mapping, the event runner, the name rules, the option arrays |
| `Driver\Document\MongoDbConnection` | DocumentConnection over ext-mongodb and `MongoDB\Client` |
| `Connection\ConnectionRegistry` | The application's named connections, typed access, health check, shutdown |
| `ValueObject\KeyValueConnectionParams`, `SentinelConfig` | Address, database, credentials, timeouts, persistence, Sentinel discovery |
| `ValueObject\Limit`, `StreamTrim`, `Consumer`, `StreamReadOptions`, `PendingRange` | Options Redis takes together |
| `ValueObject\PendingEntry`, `StreamInfo` | Decoded XPENDING lines and XINFO STREAM |
| `ValueObject\DocumentConnectionParams`, `WriteConcern` | Hosts, database, credentials, TLS, timeouts, concerns (§4.2) |
| `ValueObject\FindOptions`, `AggregateOptions`, `FindAndModifyOptions`, `IndexOptions`, `BulkOperation` | Options MongoDB takes together; one operation of a bulk write |
| `ValueObject\UpdateResult`, `BulkWriteResult` | What a write matched, changed, inserted, deleted and upserted |
| `Enum\ListPosition`, `Enum\Aggregate` | Redis keywords as enums (E-003) |
| `Enum\ReadPreference`, `Enum\ReadConcern`, `Enum\ReturnDocument` | MongoDB settings as enums |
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

## 4. Document Family

### 4.1 Operations

| Group | Operations |
|---|---|
| Writes | insertOne, insertMany (ordered or not), updateOne, updateMany, replaceOne (upsert on each), deleteOne, deleteMany, bulkWrite (ordered or not) |
| Reads | findOne, find, countDocuments, estimatedDocumentCount, distinct, aggregate (arrays or `MongoDB\Builder\Pipeline`) |
| Find and modify | findOneAndUpdate, findOneAndReplace (the document before or after), findOneAndDelete |
| Indexes | createIndex (name, unique, sparse, expiry, partial filter), dropIndex, listIndexes |
| Collections | createCollection, dropCollection, listCollectionNames |
| Others | runCommand (any database command), transaction (§4.4) |
| GridFS | upload, download, delete, rename, find (`GridFsBucket`, §4.5) |

Updates take operators or an update pipeline; replacements take no
operator; the library refuses either mistake before sending (6226).

### 4.2 Connection

`MongoDbConnection` opens a `MongoDB\Client` on first use with the
parameters' connection string, which holds the hosts only, and their
options, which hold the credentials (ADR-018). `connect()` sends a ping,
so a wrong host, a refused credential or a failed TLS handshake
surfaces there (6200); `ping()` never throws; `disconnect()` drops the
client and the next use opens another. The driver pools its sockets.

| Parameter | Default | Rule |
|---|---|---|
| `database` | — | 1 to 63 characters; no space, control character or `/\."$*<>:|?` |
| `hosts` | `['127.0.0.1:27017']` | `host` or `host:port` (`[::1]:27017`); exactly one, without a port, with `srv`; exactly one with `directConnection` |
| `replicaSet`, `appName` | none | letters, digits, `.`, `_`, `-`; printable ASCII |
| `username`, `password`, `authSource` | none, `''`, `admin` | the password is `#[\SensitiveParameter]` and masked in dumps |
| `tls`, `tlsCaFile` | off, none | the CA file needs `tls`; no option turns certificate checks off |
| `serverSelectionTimeout`, `connectTimeout`, `socketTimeout` | 5, 10, 30 seconds | above zero |
| `writeConcern` | majority within 10 000 ms | `w` at least 1, `"majority"` or a tag; `journal` optional |
| `readPreference`, `readConcern` | primary, the server's | enums |

Retryable writes and reads are on.

### 4.3 Types

Documents come back as PHP arrays at every depth; BSON values
(`ObjectId`, `UTCDateTime`, `Decimal128`, `Binary`) stay the library's
objects. A field named by a decimal integer becomes an integer key, so
documents are typed `array<array-key, mixed>`. `find()` and
`aggregate()` return generators: the cursor opens when the loop starts
and the following batches are fetched as it goes. `insertOne()` returns
the `_id`, generated when the document has none; `insertMany()` the ids
in order. Writes return UpdateResult or BulkWriteResult with the counts
the server reported; `runCommand()` returns the reply as a one-item
list, or the documents of the cursor the command opened.

### 4.4 Transactions

`transaction(callable(DocumentClient): T): T` starts a session, gives
the work a client bound to it and runs the work through
`MongoDB\with_transaction()`, which runs it again on
TransientTransactionError and sends the commit again on
UnknownTransactionCommitResult, for up to 120 seconds (ADR-019). A
package failure whose previous exception carries the transient label is
handed back as that exception so the retry happens. The work's own
exceptions abort and reach the caller unchanged; a commit still unknown
throws 6225; transactions do not nest (6226); the session ends when
`transaction()` returns, after which the bound client refuses every
operation (6220). Transactions need a replica set or a sharded cluster.

### 4.5 GridFS

`GridFsBucket` (bucket `fs` by default) streams a file into chunks and
returns its new id, streams it back into an open stream, deletes it with
its chunks, renames it and lists the file documents (FindOptions apply).
A missing id throws FileNotFoundException (6227); the source and the
destination must be open streams (6226).

### 4.6 Arguments checked before sending

| Rule | Where |
|---|---|
| Collection names of 1 to 255 bytes of UTF-8, no `$` or NUL, not `system.*` | every operation on a collection |
| A field name not starting with `$`, no NUL | distinct |
| A bucket name of letters, digits, `.`, `_`, `-` | GridFsBucket |
| A list of at least one document, operation or stage | insertMany, bulkWrite, aggregate |
| Each bulk operation a `BulkOperation` | bulkWrite |
| At least one key | createIndex |
| One index other than `_id_`; never `*` | dropIndex |
| A command name first, of letters, digits and `_` | runCommand |
| No `After` and no upsert | findOneAndDelete |
| Limit and skip 0 or more; time limits of 1 ms or more; a hint that names an index | FindOptions, AggregateOptions, FindAndModifyOptions |
| An index name of 1 to 127 bytes; an expiry of 0 or more seconds | IndexOptions |
| Values BSON can encode; operators where an update needs them and none in a replacement | the library, mapped to 6226 |

### 4.7 Failures

| Driver or library exception | Package exception |
|---|---|
| BulkWriteException with a duplicate key (11000, 11001, 12582) | DuplicateKeyException 6221 |
| BulkWriteException with a write concern error only | WriteConcernException 6222 (the write took effect on the primary) |
| BulkWriteException in insertMany or bulkWrite | BulkWriteFailedException 6223, with the counts and the failures by position |
| ExecutionTimeoutException (`maxTimeMS`) | OperationTimedOutException 6224 |
| CommandException, ServerException, another write error | CommandFailedException 6220, with the server's code and name |
| No server selected in time; AuthenticationException | ConnectionException 6200 |
| A socket that breaks during an operation | ConnectionException 6201 |
| InvalidArgumentException, UnexpectedValueException, UnsupportedException | ArgumentException 6226 |
| GridFS FileNotFoundException | FileNotFoundException 6227 |
| Any other driver exception | CommandFailedException 6220 |

The original exception is always the previous one, so its error labels
stay readable. A reply of an unexpected shape is UnexpectedReplyException
6228.

## 5. Connections and the Registry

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
`.`, `_`, `-`, not only digits), returns them typed (`keyValue()`,
`document()`),
checks their health (`healthCheck()`: name → PING answered) and closes
them (`disconnectAll()`). It is immutable.

## 6. Error Codes: NS 6200–6399

| Code | Case | Exception (family) |
|---|---|---|
| 6200 | ConnectionFailed | ConnectionException (Runtime) |
| 6201 | ConnectionLost | ConnectionException (Runtime) |
| 6202 | MasterNotResolved | ConnectionException (Runtime) |
| 6220 | DocumentCommandFailed | CommandFailedException (Runtime) |
| 6221 | DuplicateKey | DuplicateKeyException (Conflict) |
| 6222 | WriteConcernFailed | WriteConcernException (Runtime) |
| 6223 | BulkWriteFailed | BulkWriteFailedException (Runtime) |
| 6224 | OperationTimedOut | OperationTimedOutException (DeadlineExceeded) |
| 6225 | TransactionCommitUnknown | TransactionException (Runtime) |
| 6226 | InvalidDocumentArgument | ArgumentException (Validation) |
| 6227 | FileNotFound | FileNotFoundException (NotFound) |
| 6228 | UnexpectedDocumentReply | UnexpectedReplyException (Protocol) |
| 6229–6259 | kept for the Document family | — |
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
types and sizes; they never carry values, keys, filters, documents, ids
or credentials (ADR-006, Spec V4.3.3 E-047). An error reply is named by its kind, the reply's
first word when it is an upper-case code (`WRONGTYPE`); the server's
text can repeat keys and arguments (the first arguments of a command it
does not know, the key of a NOGROUP reply), so it stays in
`CommandFailedException::$reply`, as is the driver's message for a
Document failure; `CommandFailedException::$serverCode` holds MongoDB's
error code.

## 7. Events

With a PSR-14 dispatcher, RedisKeyValueClient dispatches CommandExecuted
(command, milliseconds) after each answered command and CommandFailed
(command, milliseconds, exception) before a failure reaches the caller.
A transaction reports MULTI, each command and EXEC (ADR-013).
MongoDocumentClient and GridFsBucket report one event per operation,
named after it (`insertOne`, `find`, `upload`, the command name of
`runCommand()`); `find()` and `aggregate()` report when the cursor
opens, and a failure while iterating is thrown without an event. A
transaction reports its operations, not the commit.

## 8. ARFA 1.3

Level 1 (structural). Concrete classes are final; values, the clients,
the bucket and the registry are `final readonly`; the only mutable state
is each driver's open client, MongoDbConnection's included (checked by
the conformance suite). No duck typing,
no `object` parameters, no getters without logic, named arguments at
call sites of three or more (Spec V4.3.3 §30), at most four parameters
per method (§13).

### 8.1 Enums (E-003)

Backed: `NoSqlCode` (read by kariricode/exception's ErrorCode),
`ListPosition` and `Aggregate` (their values are the Redis keywords sent
as they are), `ReadPreference` and `ReadConcern` (their values are
MongoDB's option values). Pure: `ReturnDocument`, mapped to the
library's constants.

## 9. Ecosystem

| Package | Relation |
|---|---|
| kariricode/contract ^2.14.1 | exception families |
| kariricode/exception ^2.1.4 | code table, family bases |
| psr/event-dispatcher ^1.0 | events |
| ext-redis, predis/predis ^3.0 | suggested Key-Value drivers |
| ext-mongodb ^2.5, mongodb/mongodb ^2.5 | suggested Document driver and library |
| kariricode/queue, kariricode/cache, kariricode/tenancy | may use the Key-Value family (streams, strings, prefixes) |

## 10. Security

### 10.1 Injection

Commands go as separate, length-prefixed bulk strings; no value is
parsed by the server as a command, so values need no escaping (OWASP
ASVS 5.0 V1.2.4). SCAN's MATCH pattern escapes the prefix's glob
characters. Lua scripts are code: their source must come from the
application, never from input (CWE-94, V1.3.2); keys reach them through
KEYS, under the prefix.

MongoDB filters, updates and pipelines are BSON documents, never query
text. A filter value taken from input as an array can still carry an
operator (`['password' => ['$ne' => '']]`): applications cast input to
the scalar type they expect before using it in a filter (CWE-943,
V1.2.4). `$where`, `$function` and `$accumulator` run JavaScript on the
server and take code, never input; servers that need none of them run
with server-side JavaScript off.

### 10.2 Isolation

The prefix scopes every key and channel, on both drivers (V8.4.1);
DBSIZE and FLUSHDB are refused under a prefix. A Lua script can still
name keys outside the prefix in its body.

A Document connection uses one database; collection names are checked
(§4.6). `runCommand()` and aggregation stages such as `$lookup` and
`$out` can name other databases or collections: what the connection may
reach is set by the user's roles on the server.

### 10.3 Credentials

Passwords are `#[\SensitiveParameter]`, masked in `__debugInfo()` and
never in messages; the endpoint (host and port, or the MongoDB
connection string, which holds no credential) is. The server's error
text, which can repeat keys and arguments, is kept out of messages
(§6).

### 10.4 Fail closed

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
| Unacknowledged MongoDB write (`w: 0`) | ConfigurationException 6370 when the parameters are built |
| Duplicate key | DuplicateKeyException 6221, never a count of 0 |
| Write concern not met in time | WriteConcernException 6222, saying the write took effect |
| Refusals inside a bulk write | BulkWriteFailedException 6223 with what took effect |
| Query past its time limit | OperationTimedOutException 6224 |
| Commit result unknown after the retries | TransactionException 6225 |
| Missing GridFS file | FileNotFoundException 6227 |
| Document of another shape | UnexpectedReplyException 6228, never cast |

The suites' `fail-closed` group holds these cases.

### 10.5 OWASP ASVS 5.0, level 2

| Control | Requirement |
|---|---|
| Arguments as bulk strings; prefix escaped in SCAN | V1.2.4 |
| Scripts from the application only (documented) | V1.3.2 |
| Prefix on every key; whole-database commands refused | V8.4.1 |
| No values or credentials in messages and dumps | V16.2.5 |
| Errors thrown, never turned into values | V16.5.3 |
| BSON documents, never query text; operator injection documented | V1.2.4 |
| TLS to MongoDB, certificate checks always on | V12.3.1 |
| TLS to the Redis store | V12.3.1: not offered (§12) |

## 11. Quality Gates

KaririCode Specification 4.6.0 §29.1 through kcode 1.8.0 (ADR-011); the
record is `docs/quality/QD-V460-COMPLIANCE.md`. The Document suites run
against MongoDB 9.0.9 as a one-node replica set with test commands on,
and the mutation gate runs one mutant at a time (ADR-017).

## 12. Known Limitations

| # | Limitation | Until |
|---|---|---|
| L-1 | The Search family (Elasticsearch, OpenSearch) is not released | it is verified against its server |
| L-2 | No Redis Cluster mode | per-command key routing is added |
| L-3 | No TLS (`rediss://`) | a later release adds TLS parameters |
| L-4 | No SUBSCRIBE/PSUBSCRIBE; PUBLISH only | a subscriber with its own connection is added |
| L-5 | Master discovery happens when a connection opens | — (by design, ADR-009) |
| L-6 | Events share no marker with kariricode/database | a shared marker exists in kariricode/contract |
| L-7 | `PredisConnection` needs psr/http-message 2: every Predis 3 release (3.0.0 to 3.8.0) accepts psr/http-message 1, but its stream connection then fails to load with a fatal error when it opens | Predis narrows its constraint or loads with psr/http-message 1 |
| L-8 | Verified end to end on Redis 7.0.15 only: Valkey is not tested, and HEXPIRE and HTTL (Redis 7.4, Valkey 9.0) are checked by the unit suites | a run against Redis 7.4 or later and Valkey |
| L-9 | No change streams, client-side field level encryption or Queryable Encryption, and no client-side operation timeout (`timeoutMS`) | each gets its own decision |
| L-10 | The Document family is verified on MongoDB 9.0.9 as a one-node replica set: sharded clusters, older servers and Atlas are not tested | runs against them |

## 13. Errata

### 13.1 4.0.0 against the 4.0.0 tarball (2026-12-06)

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

### 13.2 4.1.0 against the tarball's Document family (2026-12-16)

| # | Tarball | 4.1.0 |
|---|---|---|
| D-01 | A write concern enum that sent `"journal"` and `"0"` as `w` values, refused by MongoDB as unknown tag sets | `WriteConcern`: `w` of at least 1, `"majority"` or a tag; `journal` and the time limit as fields (ADR-018) |
| D-02 | `findOne()` declared an array while its type map returned objects | Arrays at every depth, by the connection's type map |
| D-03 | Messages that interpolated document and file ids | No ids, filters or documents in messages |
| D-04 | A client, a collection class and a cursor, never run against a server | One client over the official library, verified against MongoDB 9.0.9 (ADR-017) |
| D-05 | An aggregation builder of its own | The library's builder (ADR-007) |

## 14. References

- Redis protocol specification (RESP2); Redis command reference; Redis
  documentation: "Transactions", "Redis Streams", "High availability with
  Redis Sentinel", "Sentinel clients guidelines".
- phpredis 6 documentation; Predis 3 documentation.
- MongoDB Driver specifications: "CRUD", "Connection String", "URI
  Options", "Server Selection", "Retryable Writes", "Retryable Reads",
  "Transactions", "Convenient API for Transactions", "GridFS"; MongoDB
  manual: "Write Concern", "Read Preference", "Read Concern",
  "Transactions"; mongodb/mongodb 2 documentation; CWE-943.
- PSR-14; KaririCode Spec V4.3.3; ARFA 1.3; OWASP ASVS 5.0; CWE-94.
- Sadalage and Fowler, *NoSQL Distilled*, Addison-Wesley, 2012.
