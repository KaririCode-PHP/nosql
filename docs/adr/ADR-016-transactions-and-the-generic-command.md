# ADR-016: Transactions and the Generic Command

## Status

Accepted — V4.0.0

## Date

2026-12-06

## Context

The tarball's `multi()` switched the driver into MULTI mode and returned
a Pipeline with only `exec()` and `discard()`; commands in between went
through the client's methods, which cast the queued reply (the `\Redis`
object on phpredis, a `QUEUED` status on Predis) into their own return
types, with a PHP warning where that type is an integer. A command
failing inside EXEC went unnoticed (`false` or an error object in the
returned list, and the commands after it ran), and a WATCH abort returned
an empty list on both drivers, as an empty transaction would. Both were
reproduced on the tarball's code against Redis 7.0.15.

### Prior Art

- Redis documentation, "Transactions": queued commands run in order;
  one that fails does not stop or undo the others; EXEC returns nil when
  a watched key changed.

## Decision

- `transaction(Command ...$commands)` sends MULTI, each command (each
  must answer QUEUED), then EXEC, and returns one reply per command.
- A command the server refuses to queue makes the client send DISCARD
  and rethrow, and so does a listener of the events that throws before
  EXEC (since 6.1.0): an open transaction would take the next commands of
  the connection. A command that fails inside EXEC throws
  TransactionException 6262, saying the others ran; a nil EXEC throws
  TransactionException 6263, so the caller can read again and retry.
- `watch()` and `unwatch()` give optimistic locking; WATCH holds for the
  connection, so watch, read and transaction run in sequence.
- `execute(Command)` runs a command the typed API lacks, under the
  prefix; Key marks which arguments are keys.

## Consequences

### Positive

- Every outcome of EXEC is reported, the same way on both drivers.

### Negative

- Commands in a transaction are values, not method calls; their replies
  come back in the connection's shape, undecoded.

## Alternatives Considered

- **A queuing client implementing KeyValueClient:** typed methods would
  have to return placeholders for replies that do not exist yet.

## References

- Redis documentation, "Transactions"; Redis commands MULTI, EXEC,
  DISCARD, WATCH, UNWATCH; ADR-012; ADR-015.
