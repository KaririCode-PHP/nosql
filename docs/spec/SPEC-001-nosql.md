# SPEC-001: kariricode/nosql 6.1.1

- **Status:** Stable for the Key-Value, Document and Search families
- **Version:** 6.1.1
- **Date:** 2026-12-29 (6.1.0: 2026-12-29; 6.0.0: 2026-12-18; 4.2.0 to 5.0.0: 2026-12-16 and 2026-12-17; 4.1.0: 2026-12-16; 4.0.0: 2026-12-06; the 4.0.0 tarball: 2026-03-08, never released)
- **Standards:** KaririCode Specification 4.11.1; ARFA 1.3 level 1; OWASP ASVS 5.0 level 2
- **Error codes:** NS 6200–6399 (kariricode/exception CODE-BLOCKS.md)

## 1. Purpose

kariricode/nosql is the non-relational counterpart of kariricode/database:
the connections and clients through which KaririCode applications use
stores that are not SQL. Its design has three families with their own
contracts (ADR-001): Key-Value (Redis, Valkey and other stores that speak
the Redis protocol), Document (MongoDB) and Search (Elasticsearch,
OpenSearch). 4.0.0 shipped the shared core and the Key-Value family;
4.1.0 added the Document family (ADR-017); 4.2.0 adds the Search family
(ADR-020), so all three are released.

The package depends on kariricode/contract, kariricode/exception,
kariricode/service-client (the HTTP transport of the Search family) and
PSR-14 (`psr/event-dispatcher`). The drivers of the other families are
optional: ext-redis (phpredis 6.1 or later) for PhpRedisConnection,
predis/predis 3 for PredisConnection, ext-mongodb 2.5 and
mongodb/mongodb 2.5 or later for MongoDbConnection.

## 2. Components

| Component | Role |
|---|---|
| `Contract\NoSqlConnection` | Lifecycle every store connection shares: `connect()`, `disconnect()`, `isConnected()`, `ping()` (never throws) |
| `Contract\KeyValue\RedisConnection` | Sends one command of the Redis protocol, returns the reply normalised (§6) |
| `Contract\KeyValue\*Commands` | The command groups: keys, strings, hashes, lists, sets, sorted sets, streams, scripts, server |
| `Contract\KeyValue\KeyValueClient` | All groups, plus `publish()`, `watch()`, `unwatch()`, `transaction()`, `execute()` |
| `Core\KeyValue\RedisKeyValueClient` | The only client implementation: builds, prefixes, sends, decodes, reports events |
| `Core\KeyValue\Command`, `Core\KeyValue\Key` | A command in protocol order; Key marks the arguments the prefix applies to |
| `Core\KeyValue\Replies` | One decoder per reply type of the Redis command reference |
| `Core\Driver\KeyValue\PhpRedisConnection` | RedisConnection over phpredis `rawcommand()` |
| `Core\Driver\KeyValue\PredisConnection` | RedisConnection over Predis `RawCommand` |
| `Contract\Document\DocumentConnection` | A MongoDB deployment: the database every operation uses, sessions |
| `Contract\Document\DocumentClient` | The CRUD operations, indexes, collections, `runCommand()`, `transaction()` (§4) |
| `Core\Document\MongoDocumentClient` | The only DocumentClient: checks names, calls mongodb/mongodb, maps failures, reports events |
| `Core\Document\GridFsBucket` | Files in chunks: upload, download, delete, rename, find |
| `Core\Document\Failures`, `Operations`, `Names`, `Settings` | Internal: the failure mapping, the event runner, the name rules, the option arrays |
| `Core\Driver\Document\MongoDbConnection` | DocumentConnection over ext-mongodb and `MongoDB\Client` |
| `Contract\Search\SearchConnection` | Sends one HTTP request to the cluster and returns the answer (§5.2) |
| `Contract\Search\SearchClient` | Documents, bulk, searches, scans, counts, indexes, mappings, aliases, templates, `request()` (§5) |
| `Core\Search\RestSearchClient` | The only SearchClient: checks names, builds the REST request, reads the answer by type, maps failures, reports events |
| `Core\Search\Failures`, `Operations`, `Names`, `Json`, `Reply`, `Tally` | Internal: the failure mapping, the event runner, the name rules, JSON in and out, typed reads of an answer, bulk counts |
| `Core\Driver\Search\HttpSearchConnection` | SearchConnection over a Transport of kariricode/service-client, its HttpTransport by default |
| `Core\Connection\ConnectionRegistry` | The application's named connections, typed access, health check, shutdown |
| `ValueObject\KeyValueConnectionParams`, `SentinelConfig` | Address, database, credentials, timeouts, persistence, Sentinel discovery |
| `ValueObject\Limit`, `StreamTrim`, `Consumer`, `StreamReadOptions`, `PendingRange` | Options Redis takes together |
| `ValueObject\PendingEntry`, `StreamInfo` | Decoded XPENDING lines and XINFO STREAM |
| `ValueObject\DocumentConnectionParams`, `WriteConcern` | Hosts, database, credentials, TLS, timeouts, concerns (§4.2) |
| `ValueObject\FindOptions`, `AggregateOptions`, `FindAndModifyOptions`, `IndexOptions`, `BulkOperation` | Options MongoDB takes together; one operation of a bulk write |
| `ValueObject\UpdateResult`, `BulkWriteResult` | What a write matched, changed, inserted, deleted and upserted |
| `ValueObject\SearchConnectionParams` | Hosts, as base URLs and as service-client endpoints, and credentials of a search cluster (§5.2) |
| `ValueObject\SearchRequest`, `SearchResponse` | One HTTP request before it has a host, and its answer |
| `ValueObject\WriteOptions`, `SearchBulkAction`, `AliasAction` | Refresh and conditions of a write; one action of a bulk request or of an alias change |
| `ValueObject\StoredDocument`, `SearchResult`, `SearchHit`, `SearchBulkResult` | A document with its version; the hits, totals and aggregations of a search; what a bulk request did |
| `Enum\ListPosition`, `Enum\Aggregate` | Redis keywords as enums (E-003) |
| `Enum\ReadPreference`, `Enum\ReadConcern`, `Enum\ReturnDocument` | MongoDB settings as enums |
| `Enum\Refresh`, `Enum\WriteResult` | The `refresh` values of a write; the result a write reports |
| `Event\CommandExecuted`, `Event\CommandFailed` | PSR-14 events, one per command sent |
| `Exception\*` | Coded exceptions (§7) |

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
| ExecutionTimeoutException (`maxTimeMS`) | DocumentTimedOutException 6224 |
| CommandException, ServerException, another write error | DocumentCommandFailedException 6220, with the server's code and name |
| No server selected in time; AuthenticationException | ConnectionFailedException 6200 |
| A socket that breaks during an operation | ConnectionLostException 6201 |
| InvalidArgumentException, UnexpectedValueException, UnsupportedException | InvalidDocumentArgumentException 6226 |
| GridFS FileNotFoundException | FileNotFoundException 6227 |
| Any other driver exception | DocumentCommandFailedException 6220 |

The original exception is always the previous one, so its error labels
stay readable. A reply of an unexpected shape is
UnexpectedDocumentReplyException 6228.

## 5. Search Family

### 5.1 Operations

| Group | Operations | REST API |
|---|---|---|
| Documents | index (under an id, or a new one), create (a new id only), get, exists, mget, update (a partial document; `docAsUpsert`), delete | `_doc`, `_create`, `_mget`, `_update` |
| Bulk | bulk: index, create, update (with upsert) and delete actions in one request | `_bulk` (NDJSON) |
| Searches | search, scan (every hit, a page at a time), count, deleteByQuery | `_search`, `_search/scroll`, `_count`, `_delete_by_query` |
| Indexes | createIndex (settings, mappings), deleteIndex, indexExists, refresh, putMapping, mapping | index, `_mapping`, `_refresh` |
| Aliases and templates | updateAliases (several actions applied together), resolveAlias, putIndexTemplate, deleteIndexTemplate | `_aliases`, `_alias`, `_index_template` |
| Others | request (any API; the decoded answer back) | — |

The query DSL is the array the API takes (ADR-004). Writes take
WriteOptions: `refresh` (`false`, `wait_for`, `true`), a sequence number
and a primary term together for a conditional write (not on create),
`docAsUpsert` (update only).

### 5.2 Connection

`HttpSearchConnection` sends each request through a Transport of
kariricode/service-client, its HttpTransport by default (HTTP/1.1 over
PHP streams), with the host of the parameters in use and the
Authorization header (ADR-021). GET, HEAD and the POSTs the client marks
safe (a search, a count, mget, a scan's first page) pass to the next
host when one does not answer, and the connection stays on the host
that answered; no host answering is 6200. Any other request goes to one
host: when it does not answer, 6201, since the server may or may not
have run it. An answer past the transport's size limit is 6307 and goes
to no other host. `connect()` reads the root document (6200 when no host
answers or the answer is not 200, as with refused credentials); `ping()`
sends HEAD `/` and never throws; `disconnect()` forgets the connected
state, since each request opens its own connection.

| Parameter | Default | Rule |
|---|---|---|
| `hosts` | `['http://127.0.0.1:9200']` | a list of base URLs: `http` or `https`, a host name or an IP address, an optional port (1 to 65535) and path; no credentials, query or fragment; the trailing slash and a default port dropped; each also a `ServiceEndpoint` in `$endpoints` |
| `username`, `password` | none, `''` | Basic; a username of 1 to 1024 bytes without a colon or control character; a password needs a username |
| `apiKey` | `''` | the encoded key the cluster returned, sent as `ApiKey`; not with a username |
| — | — | credentials only with `https` on every host other than the loopback (127.0.0.1, ::1, localhost) |

The password and the key are `#[\SensitiveParameter]` and masked in
dumps. The time limit of a request and the size limit of an answer are
the transport's: HttpTransport waits 30 seconds and reads up to 16 MiB
by default (`new HttpTransport(defaultTimeoutSeconds: …,
maxResponseBytes: …)`). It verifies TLS peers and their names against
the certificates PHP's OpenSSL trusts (`openssl.cafile`,
`openssl.capath`, or the system's store), returns redirects without
following them, and opens one connection per request.

### 5.3 Types

| Operation | Returns |
|---|---|
| index | the id, the one given or the one the server made |
| get, mget | StoredDocument (index, id, source, version, sequence number, primary term), or null for a missing document; mget by id in the order asked |
| exists, indexExists | bool |
| update | WriteResult: `Updated`, `Noop`, `Created` (by the upsert) or `NotFound` |
| delete | true when a document was deleted, false when none had the id |
| bulk | SearchBulkResult: created, updated, deleted, not found, unchanged and failed counts, the ids by position, the time taken |
| search | SearchResult: total and whether it is exact (false for a lower bound, and for a search that tracks no total), the highest score, the hits, the aggregations as the server returned them, the time taken |
| scan | a generator of SearchHit (index, id, score, null when sorted, source, sort values, highlight) |
| count, deleteByQuery | the documents counted or deleted |
| mapping | the mappings of the index |
| resolveAlias | the indexes behind the alias, sorted; empty when the alias does not exist |
| request | the decoded answer; empty for an answer without a body |

Sources come back as PHP arrays at every depth. A field named by a
decimal integer becomes an integer key, so sources are typed
`array<array-key, mixed>`.

### 5.4 Searches and Scans

Searches send `allow_partial_search_results=false`: a shard that fails
fails the search (6300) instead of dropping its hits. The cluster applies
that to a search and to the first page of a scan, not to the later pages
or to a count, which come with a status of success. `scan()` and
`count()` therefore read how many shards took part, and throw 6300 when
one failed or had no copy to ask, which OpenSearch counts as neither
successful nor failed. An answer with `timed_out: true`, after the
`timeout` of the body, throws 6303.

`scan()` opens a scroll kept alive for one minute, sorted by `_doc`
unless the body sorts, with pages of `pageSize` hits (1 to 10 000; the
body takes no `size` or `from`), reads each page as the loop asks, and
clears the scroll when the loop ends, early or not. A first page with no hits
and no scroll ends it too: OpenSearch answers so where a pattern matches no
index. A clear that fails
is reported by its event only: the hits are read, and the server drops
the scroll when its minute ends. `deleteByQuery()` refuses an empty
query, aborts on a version conflict, and throws 6300 when the answer
lists failures.

### 5.5 Arguments checked before sending

| Rule | Where |
|---|---|
| One index, alias or template name: lowercase, 1 to 255 bytes, not `.` or `..`, not starting with `-`, `_` or `+`, no wildcard, comma, space or any of `\ / ? " < > \| # : %` | every API that acts on one: documents, bulk actions, deleteByQuery, createIndex, deleteIndex, indexExists, putMapping, mapping, aliases, templates |
| One name or a list of names, each by the rule above with `*` allowed | search, scan, count, refresh |
| An id of 1 to 512 bytes of UTF-8, not `.` or `..`; percent-encoded in the path | documents, mget, bulk actions |
| Documents, changes, bodies, mappings and templates: JSON objects (arrays with string keys); values `json_encode()` can encode | every API with a body |
| A sequence number of 0 or more and a primary term of 1 or more, together; none on create; `docAsUpsert` on update only | WriteOptions |
| At least one id, action or alias action, each of its type | mget, bulk, updateAliases |
| A page size of 1 to 10 000, and no `size` or `from` in the body | scan |
| A query clause that is not empty | deleteByQuery |
| GET, HEAD, POST, PUT or DELETE; a path that starts with `/` and holds no `..` segment, `?`, `#`, space or control character; only a POST marked safe | request, SearchRequest |

### 5.6 Failures

| Answer | Package exception |
|---|---|
| 401 | ConnectionFailedException 6200: the cluster refused the credentials |
| 404 with `index_not_found_exception` | IndexNotFoundException 6305 |
| 409 (a version conflict, an id that exists on create) | VersionConflictException 6301 |
| 429 | RejectedException 6304, with the Retry-After seconds when the answer has them; nothing ran |
| 408, 504, or a body with `timed_out: true` | SearchTimedOutException 6303 |
| Any other error status | SearchRequestFailedException 6300: `$serverCode` holds the HTTP status, `$errorType` the error's type, `$reply` its reason |
| A page of a scan or a count that not every shard answered, or a refresh that a shard failed | SearchRequestFailedException 6300: `$serverCode` holds the status of success, `$errorType` and `$reply` come from the first shard that failed, empty when the answer names none |
| Actions of a bulk request that failed | SearchBulkFailedException 6302: `$result` counts what took effect, `$failures` the error types by position |
| An answer that is not a JSON object of the expected shape | UnexpectedSearchReplyException 6307, with its `ReplyShape` and the field |
| No host answers | ConnectionFailedException 6200 for a read, ConnectionLostException 6201 for a write |
| A circuit breaker of the application's transport is open | ConnectionFailedException 6200; nothing was sent |

Outcomes the APIs define are results, not failures: a missing document
(`get()` null, `exists()` false, `delete()` false, `update()`
NotFound), a missing alias (`resolveAlias()` empty), an index that does
not exist for `indexExists()`. Any other API given a missing index
throws 6305, never an empty result.

## 6. Connections and the Registry

`RedisConnection::execute()` returns `true` for a status, `null` for nil,
an `int`, a `string`, or a list of these, and throws
KeyValueCommandFailedException for an error reply at any depth,
UnexpectedKeyValueReplyException for anything else (ADR-003). Connections open on first use; `connect()` opens ahead
of time.

| | PhpRedisConnection | PredisConnection |
|---|---|---|
| Send | `rawcommand()` | `executeCommand(new RawCommand(...))` |
| nil | false → null; `OPT_NULL_MULTIBULK_AS_NULL` for arrays | null |
| Error reply | false and `getLastError()`, or a RedisException on a healthy connection → KeyValueCommandFailedException | ServerException, or an error response inside EXEC → KeyValueCommandFailedException |
| Broken connection | RedisException on a closed socket → ConnectionLostException 6201; reopened on the next command, never by phpredis itself (`OPT_MAX_RETRIES` 0) | any other Predis exception, or a plain RuntimeException of Predis 3.0.0 and 3.0.1 → 6201; reopened on the next command |
| Credentials | `auth()` with a password or `[username, password]`; a username without a password is refused when the parameters are built (6370) | `username`, `password` parameters, sent on connect |
| Persistent | `pconnect()`, then RESET (Redis 6.2 or later): phpredis pools sockets by host and port, whatever the id, unless its pools are off | `persistent` parameter with the id `kariricode-nosql:{database}:{username}`, or `{database}/{name}:{username}` for a connection with a name, then ECHO: a socket that answers something else is closed and replaced |
| Sentinel | `SENTINEL get-master-addr-by-name` through `rawcommand()` on each Sentinel in turn | the same command through a Predis client per Sentinel |

ConnectionRegistry holds named connections (names of letters, digits,
`.`, `_`, `-`, not only digits), returns them typed (`keyValue()`,
`document()`, `search()`), checks their health (`healthCheck()`: name →
the store answered a ping) and closes them (`disconnectAll()`). It is
immutable.

## 7. Error Codes: NS 6200–6399

| Code | Case | Exception, interface (family) |
|---|---|---|
| 6200 | ConnectionFailed | ConnectionFailedException, ConnectionException (Runtime) |
| 6201 | ConnectionLost | ConnectionLostException, ConnectionException (Runtime) |
| 6202 | MasterNotResolved | MasterNotResolvedException, ConnectionException (Runtime) |
| 6220 | DocumentCommandFailed | DocumentCommandFailedException, CommandFailedException (Runtime) |
| 6221 | DuplicateKey | DuplicateKeyException (Conflict) |
| 6222 | WriteConcernFailed | WriteConcernException (Runtime) |
| 6223 | BulkWriteFailed | BulkWriteFailedException (Runtime) |
| 6224 | OperationTimedOut | DocumentTimedOutException, OperationTimedOutException (DeadlineExceeded) |
| 6225 | TransactionCommitUnknown | TransactionCommitUnknownException, TransactionException (Runtime) |
| 6226 | InvalidDocumentArgument | InvalidDocumentArgumentException, ArgumentException (Validation) |
| 6227 | FileNotFound | FileNotFoundException (NotFound) |
| 6228 | UnexpectedDocumentReply | UnexpectedDocumentReplyException, UnexpectedReplyException (Runtime) |
| 6229–6259 | kept for the Document family | — |
| 6260 | CommandFailed | KeyValueCommandFailedException, CommandFailedException (Runtime) |
| 6261 | UnexpectedReply | UnexpectedKeyValueReplyException, UnexpectedReplyException (Runtime) |
| 6262 | TransactionFailed | TransactionFailedException, TransactionException (Runtime) |
| 6263 | TransactionAborted | TransactionAbortedException, TransactionException (Runtime) |
| 6264 | InvalidArgument | InvalidCommandArgumentException, ArgumentException (Validation) |
| 6265 | RefusedUnderPrefix | RefusedUnderPrefixException, ArgumentException (Validation) |
| 6300 | SearchRequestFailed | SearchRequestFailedException, CommandFailedException (Runtime) |
| 6301 | VersionConflict | VersionConflictException (Conflict) |
| 6302 | SearchBulkFailed | SearchBulkFailedException (Runtime) |
| 6303 | SearchTimedOut | SearchTimedOutException, OperationTimedOutException (DeadlineExceeded) |
| 6304 | SearchRejected | RejectedException (ResourceExhausted) |
| 6305 | IndexNotFound | IndexNotFoundException (NotFound) |
| 6306 | InvalidSearchArgument | InvalidSearchArgumentException, ArgumentException (Validation) |
| 6307 | UnexpectedSearchReply | UnexpectedSearchReplyException, UnexpectedReplyException (Runtime) |
| 6308–6349 | kept for the Search family | — |
| 6350–6369 | not used (the tarball's serializers, ADR-014) | — |
| 6370 | InvalidOption | InvalidOptionException, ConfigurationException (Configuration) |
| 6371 | DriverUnavailable | DriverUnavailableException, ConfigurationException (Configuration) |
| 6372 | ConnectionNotRegistered | ConnectionNotFoundException (NotFound) |
| 6373 | WrongConnectionType | WrongConnectionTypeException, ConfigurationException (Configuration) |

Each code has its own final class, built only by its named constructors,
one per rule, with no text from the caller (ADR-022); the interfaces of
the table take the failures of their codes. Messages start with
`[NS_NNNN]` and name commands, endpoints, options, types and sizes; they
never carry values, keys, filters, documents, ids or credentials (ADR-006,
Specification 4.8.1 E-047). An error reply is named by its kind, the
reply's first word when it is an upper-case code
(`KeyValueCommandFailedException::$kind`, such as `WRONGTYPE`); the
server's text can repeat keys and arguments (the first arguments of a
command it does not know, the key of a NOGROUP reply), so it stays in
`CommandFailedException::$reply`, as do the driver's message for a
Document failure and the error's reason for a Search failure.
`DocumentCommandFailedException::$serverCode` and `$codeName` hold
MongoDB's error code and name; `SearchRequestFailedException::$serverCode`
holds the HTTP status of a Search answer and `$errorType` the type of its
error (`parsing_exception`). An unexpected reply keeps the shape it should
have had as a `ReplyShape` (`$expected`), and a Search answer that lacks a
field names it (`$field`). Messages of the Search family never quote a
path, which can hold ids.

## 8. Events

With a PSR-14 dispatcher, RedisKeyValueClient dispatches CommandExecuted
(command, milliseconds) after each answered command and CommandFailed
(command, milliseconds, exception) before a failure reaches the caller.
A transaction reports MULTI, each command and EXEC (ADR-013).
MongoDocumentClient and GridFsBucket report one event per operation,
named after it (`insertOne`, `find`, `upload`, the command name of
`runCommand()`); `find()` and `aggregate()` report when the cursor
opens, and a failure while iterating is thrown without an event. A
transaction reports its operations, not the commit. RestSearchClient
reports one event per operation, named after it (`index`, `search`,
`bulk`); a scan reports `scan` for its first page, `scroll` for each
page after it and `clearScroll` at its end. No event has a field for a
body, an id or a query, but the exception of CommandFailed holds the
server's text (§7), which can repeat them.

## 9. ARFA 1.3

Level 1 (structural). Concrete classes are final; values, the clients,
the bucket and the registry are `final readonly`; the only mutable state
is each driver's open client, MongoDbConnection's included, and
HttpSearchConnection's host in use and connected flag (checked by the
conformance suite). No duck typing,
no `object` parameters, no getters without logic, named arguments at
call sites of three or more (Spec V4.3.3 §30), at most four parameters
per method (Specification 4.8.1 §13; promoted constructor parameters of
values excepted).

### 9.1 Enums (E-003)

Backed: `NoSqlCode` (read by kariricode/exception's ErrorCode),
`ListPosition` and `Aggregate` (their values are the Redis keywords sent
as they are), `ReadPreference` and `ReadConcern` (their values are
MongoDB's option values), `Refresh` (the values of the `refresh`
parameter) and `WriteResult` (the `result` values a write reports).
Pure: `ReturnDocument`, mapped to the library's constants.

## 10. Ecosystem

| Package | Relation |
|---|---|
| kariricode/contract ^2.14.1 | exception families |
| kariricode/exception ^3.0 | code table, family bases |
| psr/event-dispatcher ^1.0 | events |
| ext-redis, predis/predis ^3.0 | suggested Key-Value drivers |
| ext-mongodb ^2.5, mongodb/mongodb ^2.5 | suggested Document driver and library |
| kariricode/service-client ^6.0 | the HTTP transport of HttpSearchConnection (`Transport`, `HttpTransport`, `ServiceEndpoint`) |
| kariricode/queue, kariricode/cache, kariricode/tenancy | may use the Key-Value family (streams, strings, prefixes) |

## 11. Security

### 11.1 Injection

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

Search bodies are JSON written by `json_encode()`, never query text
joined from strings; names are checked, ids are checked and
percent-encoded, so a value cannot change the API or the index a request
reaches (§5.5).
Inside the DSL, three things take more than values: `script` (Painless,
in queries, updates and aggregations) is code, built from constants
with values passed as `params`; `query_string` parses its text as
Lucene query syntax, so input goes in `match`, `multi_match` or
`simple_query_string`, not there; `request()` takes its method and path
from the application, never from input (CWE-943, V1.2.4).

### 11.2 Isolation

The prefix scopes every key and channel, on both drivers (V8.4.1);
DBSIZE and FLUSHDB are refused under a prefix. A Lua script can still
name keys outside the prefix in its body.

A persistent connection never works in the database or as the user of
the connection that used the socket before (V8.4.1), nor in a transaction
or with a reply that a request left there when it ended half-way: §6 says
how each driver keeps them apart. Through Predis, the keys that request
watched stay watched with a Predis before 3.9.0 or a Redis before 6.2, so
the next transaction can throw 6263 once, and a user without permission
for ECHO gets a new socket each time. Code outside this package that calls
phpredis's `pconnect()` with the same host and port shares its pool and
finds the socket as this package left it. Two persistent connections that
one process holds need a `name` each, or they can share a socket, and one
can end the `watch()` of the other.

A Document connection uses one database; collection names are checked
(§4.6). `runCommand()` and aggregation stages such as `$lookup` and
`$out` can name other databases or collections: what the connection may
reach is set by the user's roles on the server.

A Search connection reaches what its credentials allow. An API that acts
on one index, alias or template takes one exact name, so
`deleteIndex('logs-*')` is refused before it is sent: OpenSearch would
delete every index that matches, Elasticsearch refuses it by default.
Reads take patterns, and `request()` sends whatever path the
application gives it.

### 11.3 Credentials

Passwords are `#[\SensitiveParameter]`, also where a connection passes
them on, so PHP leaves them out of stack traces; they are masked in
`__debugInfo()` and never in messages; the endpoint (host and port, or
the MongoDB connection string, which holds no credential) is. The
server's error text, which can repeat keys and arguments, is kept out of
messages (§7). An exception of Predis holds its connection with the
password, so a dump of an exception can show it. Search credentials
travel in the Authorization header only, never in a URL (V14.2.1), and
only over https unless every host is the loopback (§5.2).

### 11.4 Fail closed

| Case | Behaviour |
|---|---|
| Error reply | CommandFailedException, never false or 0 |
| Reply of another shape | UnexpectedReplyException, never cast |
| Invalid argument | ArgumentException before sending |
| Watched key changed | TransactionException 6263 |
| Connection lost after WATCH or inside a transaction | ConnectionException 6201; the transaction does not run, unless EXEC was on its way |
| Failure inside EXEC | TransactionException 6262 |
| Group exists | `xGroupCreate()` false; any other failure thrown |
| A `username` without a password | ConfigurationException 6370 when the parameters are built, never the default user |
| No Sentinel answers | ConnectionException 6202 |
| A server that refuses to clear a pooled socket (RESET, before Redis 6.2) | ConnectionException 6200, never the state of another connection |
| A persistent socket that a request left half-way | cleared (phpredis) or replaced (Predis) before the first command |
| Unknown connection name | ConnectionNotFoundException 6372 |
| Unacknowledged MongoDB write (`w: 0`) | ConfigurationException 6370 when the parameters are built |
| Duplicate key | DuplicateKeyException 6221, never a count of 0 |
| Write concern not met in time | WriteConcernException 6222, saying the write took effect |
| Refusals inside a bulk write | BulkWriteFailedException 6223 with what took effect |
| Query past its time limit | OperationTimedOutException 6224 |
| Commit result unknown after the retries | TransactionException 6225 |
| Missing GridFS file | FileNotFoundException 6227 |
| Document of another shape | UnexpectedReplyException 6228, never cast |
| Search error answer | the coded exception of §5.6, never false, 0 or an empty result |
| A shard that does not answer a search, a page of a scan or a count, or that fails a refresh | CommandFailedException 6300, never part of the hits or of the count |
| A search past its `timeout` | OperationTimedOutException 6303, never part of the hits |
| A write to a document that changed since it was read | VersionConflictException 6301 |
| Actions of a bulk request that failed | SearchBulkFailedException 6302 with what took effect |
| A cluster at capacity (429) | RejectedException 6304, with Retry-After |
| A write whose answer was lost | ConnectionException 6201, never sent again |
| A pattern where one index is meant | ArgumentException 6306 before sending |
| Credentials over plain HTTP to another machine | ConfigurationException 6370 when the parameters are built |

The suites' `fail-closed` group holds these cases.

### 11.5 OWASP ASVS 5.0, level 2

| Control | Requirement |
|---|---|
| Arguments as bulk strings; prefix escaped in SCAN | V1.2.4 |
| Scripts from the application only (documented) | V1.3.2 |
| Prefix on every key; whole-database commands refused | V8.4.1 |
| No values in messages; no credentials in messages, stack traces and dumps of the parameters | V16.2.5 |
| Errors thrown, never turned into values | V16.5.3 |
| BSON documents, never query text; operator injection documented | V1.2.4 |
| TLS to MongoDB, certificate checks always on | V12.3.1 |
| TLS to the Redis store | V12.3.1: not offered (§13) |
| Search bodies by `json_encode()`; names checked, ids checked and encoded | V1.2.4 |
| Search credentials in the Authorization header, never in a URL | V14.2.1 |
| Search credentials over https unless the host is the loopback | V12.3.1 |

## 12. Quality Gates

KaririCode Specification 4.11.1 §29.1 through the DevKit release that
`.github/workflows/ci.yml` names (ADR-011); the record of 6.1.1 is
`docs/quality/QD-V4111-COMPLIANCE.md`. The lanes `nosql-keyvalue`
and `nosql-search` keep the speed of the two clients within 1% of their
baseline (§13.4, ADR-023). The Key-Value suite runs both drivers against
the Redis server that `NOSQL_REDIS_HOST` names, and is skipped without
it; CI runs it on Redis 7.4, the image pinned by digest. The Document suites run against MongoDB 9.0.9 as a one-node replica
set with test commands on, and the mutation gate runs one mutant at a
time (ADR-017). The Search suite runs against Elasticsearch 9.6.0 and
OpenSearch 3.10.1, one node each, through service-client's HttpTransport
(ADR-020, ADR-021).

## 13. Known Limitations

| # | Limitation | Until |
|---|---|---|
| L-1 | The Search family has no point-in-time searches, node sniffing, retries with backoff or vendor helpers; scans use scroll (ADR-020, ADR-021) | each gets its own decision |
| L-2 | No Redis Cluster mode | per-command key routing is added |
| L-3 | No TLS (`rediss://`) | a later release adds TLS parameters |
| L-4 | No SUBSCRIBE/PSUBSCRIBE; PUBLISH only | a subscriber with its own connection is added |
| L-5 | Master discovery happens when a connection opens | — (by design, ADR-009) |
| L-6 | Events share no marker with kariricode/database | a shared marker exists in kariricode/contract |
| L-7 | With a Predis before 3.8.1, `PredisConnection` needs psr/http-message 1.1 or later: those releases accept 1.0, but their stream connection then fails to load with a fatal error when it opens; later releases refuse 1.0 | the library stops accepting a Predis before 3.8.1 |
| L-8 | Verified end to end on Redis 7.0.15; connections and transactions on Redis 7.4, by the suite of §12. Valkey is not tested, and HEXPIRE and HTTL (Redis 7.4, Valkey 9.0) are checked by the unit suites | an end-to-end run against Redis 7.4 or later and Valkey |
| L-9 | No change streams, client-side field level encryption or Queryable Encryption, and no client-side operation timeout (`timeoutMS`) | each gets its own decision |
| L-10 | The Document family is verified on MongoDB 9.0.9 as a one-node replica set: sharded clusters, older servers and Atlas are not tested | runs against them |
| L-11 | The Search family is verified on Elasticsearch 9.6.0 and OpenSearch 3.10.1, one node each with security off: clusters of several nodes, older servers, TLS and the servers' security features are not exercised (the Authorization header is checked by the unit suites) | runs against them |
| L-12 | Each search request opens its own connection (no keep-alive), and the certificate authority of a cluster is set through PHP's OpenSSL settings, not per connection (ADR-021) | service-client's transport keeps connections or takes a CA file |

## 14. Errata

### 14.1 4.0.0 against the 4.0.0 tarball (2026-12-06)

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

### 14.2 4.1.0 against the tarball's Document family (2026-12-16)

| # | Tarball | 4.1.0 |
|---|---|---|
| D-01 | A write concern enum that sent `"journal"` and `"0"` as `w` values, refused by MongoDB as unknown tag sets | `WriteConcern`: `w` of at least 1, `"majority"` or a tag; `journal` and the time limit as fields (ADR-018) |
| D-02 | `findOne()` declared an array while its type map returned objects | Arrays at every depth, by the connection's type map |
| D-03 | Messages that interpolated document and file ids | No ids, filters or documents in messages |
| D-04 | A client, a collection class and a cursor, never run against a server | One client over the official library, verified against MongoDB 9.0.9 (ADR-017) |
| D-05 | An aggregation builder of its own | The library's builder (ADR-007) |

### 14.3 4.2.0 against the tarball's Search family (2026-12-16)

| # | Tarball | 4.2.0 |
|---|---|---|
| S-01 | Wrappers around elasticsearch-php and opensearch-php, never run against a server | One client over the REST APIs both servers share, verified against Elasticsearch 9.6.0 and OpenSearch 3.10.1 (ADR-020) |
| S-02 | A bulk accumulator that counted two lines for every delete action, so its thresholds flushed at the wrong sizes | `bulk()` counts the items of the answer by result and reports failures by position |
| S-03 | A fluent query builder of its own | The DSL as the arrays the APIs take (ADR-004) |

## 15. References

- Redis protocol specification (RESP2); Redis command reference; Redis
  documentation: "Transactions", "Redis Streams", "High availability with
  Redis Sentinel", "Sentinel clients guidelines".
- phpredis 6 documentation; Predis 3 documentation.
- Elasticsearch REST API reference: "Document APIs", "Bulk API", "Search
  API", "Scroll API", "Count API", "Delete by query API", "Index APIs",
  "Aliases", "Index templates", "Optimistic concurrency control";
  OpenSearch API reference; kariricode/service-client 6.0; RFC 9110;
  RFC 7617.
- MongoDB Driver specifications: "CRUD", "Connection String", "URI
  Options", "Server Selection", "Retryable Writes", "Retryable Reads",
  "Transactions", "Convenient API for Transactions", "GridFS"; MongoDB
  manual: "Write Concern", "Read Preference", "Read Concern",
  "Transactions"; mongodb/mongodb 2 documentation; CWE-943.
- PSR-14; KaririCode Specification 4.8.1; ARFA 1.3; OWASP ASVS 5.0; CWE-94.
- Sadalage and Fowler, *NoSQL Distilled*, Addison-Wesley, 2012.
