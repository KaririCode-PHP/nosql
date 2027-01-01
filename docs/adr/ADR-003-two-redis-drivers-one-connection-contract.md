# ADR-003: Two Redis Drivers Behind One Connection Contract

## Status

Accepted — V4.0.0 (replaces the 4.0.0 tarball's dual clients)

## Date

2026-12-06

## Context

The tarball offered phpredis (ext-redis, fast) and Predis (pure PHP,
portable) through two client classes, one per driver, each calling its
driver's own methods through untyped `object` properties. The two
behaved differently: replies came in each driver's shape, Predis sent
some stream commands as raw commands its prefix option skips, and
phpredis turned error replies into false.

### Prior Art

- kariricode/database: one connection contract, a driver per platform.
- Both drivers can send a command exactly as given: phpredis
  `rawcommand()`, Predis `RawCommand` through `executeCommand()`.

## Decision

- `RedisConnection` is the only thing a driver implements: open, check,
  close, and `execute(string $command, list<string> $arguments)` that
  returns the reply as `true` (status), `null` (nil), `int`, `string` or
  a list of those, and throws CommandFailedException for an error reply
  at any depth.
- `PhpRedisConnection` uses `rawcommand()`; nil comes back as false,
  which becomes null, an error reply as false with the last error set,
  which throws; `OPT_NULL_MULTIBULK_AS_NULL` makes nil arrays null. A
  RedisException on a healthy connection is an error reply; on a broken
  one the connection is lost and opened again on the next command.
  phpredis's own retries are off (`OPT_MAX_RETRIES` 0, since 6.1.0): it
  would replace a lost socket by itself, and nobody would learn that
  WATCH and MULTI are gone.
- `PredisConnection` uses `RawCommand`; a status response becomes true;
  ServerException and error responses inside EXEC throw
  CommandFailedException; any other Predis exception is a lost
  connection.
- Connections open on first use. A persistent connection never works in
  the database or as the user of another: Predis keys its persistent
  sockets by both; phpredis pools them by host and port, whatever the id,
  so PhpRedisConnection sends RESET (Redis 6.2 or later) before anything
  else, which also ends a transaction and forgets the watched keys. A
  server that refuses RESET fails the connection. Up to 6.0.1 this record
  said that the id kept phpredis's sockets apart, which holds only where
  its pools are off.
- A request that ends half-way can leave an open transaction or an unread
  reply on a persistent socket. RESET clears that for phpredis, which also
  checks its pooled sockets itself. Predis before 3.9.0 takes the socket as
  it is, so PredisConnection asks for an ECHO after the sign-in and replaces
  a socket that answers something else (since 6.1.0). Predis 3.9.0 makes
  this check itself; the one here serves the releases of Predis 3 before it.
- ConnectionRegistry holds the application's named connections (it
  replaces NoSqlConnectionManager, which let any caller swap a
  connection at run time).

## Amendment — within 6.x (2026-12-29)

6.1.0 refuses two things that 6.0.1 accepted, as exceptions to Specification
4.11.0 §32.3, because the results could be wrong and nothing said so:

- A persistent phpredis connection to a server without RESET (before Redis
  6.2) fails with ConnectionFailedException 6200. 6.0.1 connected, and could
  work in the database or as the user of another connection. Where phpredis's
  pools are off (`redis.pconnect.pooling_enabled=0`), two connections that one
  process holds with the same server, database and user share one socket, as
  before, and the RESET of the second now ends the WATCH of the first.
- A phpredis connection that was lost, also one that the server closed while
  it was idle, throws ConnectionLostException 6201 once, as Predis does. In
  6.0.1 phpredis opened another one by itself, without the watched keys and
  the open transaction.

## Amendment — 6.2.0 (2027-01-01): a name for each connection, and no user without a password

- `KeyValueConnectionParams::$name` is part of what both drivers keep a persistent
  socket by (`persistentId()`: `kariricode-nosql:{database}/{name}:{username}`). Two
  connections that one process holds with the same server, database and user have a
  socket each when their names differ, and each finds its own in the next request.
  Without a name the identifier is the one of before, and two such connections can
  still share a socket. Counting the live connections would need static state, which
  the specification forbids.
- A `username` without a `password` is refused when the parameters are built
  (InvalidOptionException 6370), also for the Sentinels. Both drivers skipped the
  sign-in and worked as the default user of the server, without an error. Sending an
  empty password was the other way: Predis cannot do it with its own parameters, and
  a missing secret would be found only when the connection opens. A user that Redis
  holds with `nopass` accepts any password, so it needs nothing else here. This is an
  exception to Specification 4.11.0 §32.3, for security.
- A plain `\RuntimeException` of Predis is a lost connection (6201), or a failed one
  while it opens (6200): Predis 3.0.0 and 3.0.1 throw it on the first use of a socket
  that is gone.
- CI runs the suites of both drivers against Redis 7.4.

## Consequences

### Positive

- One client implementation, the same results on both drivers; the
  end-to-end checks run every command on both and compare.
- A driver is a hundred lines, easy to review.

### Negative

- Neither driver's own prefix, serializer or reply parsing is used.

## Alternatives Considered

- **Each driver's typed methods:** the tarball's design; two
  implementations of 120 commands that drift apart.
- **Predis only:** slower; phpredis is the common choice in production.

## References

- phpredis `rawcommand()`, `getLastError()`, `OPT_NULL_MULTIBULK_AS_NULL`,
  `OPT_MAX_RETRIES`, `redis.pconnect.pooling_enabled`; Predis
  `RawCommand`, `ServerException`; Redis protocol specification (RESP2),
  `RESET`; ADR-012.
