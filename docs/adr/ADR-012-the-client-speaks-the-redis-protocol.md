# ADR-012: The Client Speaks the Redis Protocol

## Status

Accepted — V4.0.0

## Date

2026-12-06

## Context

The tarball's two clients called each driver's methods and cast what
came back. Run against Redis 7.0.15, that showed:

- phpredis returns false for an error reply, so `incr()` on a string
  returned 0 instead of failing;
- Predis's prefix option skips raw commands, and several stream commands
  were raw, so with a prefix `xLen('orders')` saw one entry and
  `xRange('orders')` none;
- `set($key, $value, 0)` stored the value with no expiry;
- `lInsert($key, 'before', ...)` inserted after the pivot on phpredis.

### Prior Art

- The Redis protocol specification: a command is a list of bulk
  strings; the command reference gives each reply's type.
- Predis builds commands as objects with a reply parser per command.

## Decision

- RedisKeyValueClient builds every command in protocol order as a
  Command (name and arguments, keys marked as Key), sends it through
  RedisConnection::execute() and decodes the reply with Replies, one
  decoder per reply type of the command reference.
- A decoder accepts only the shape the reference gives and throws
  UnexpectedReplyException otherwise; nothing is cast into shape.
- Arguments are checked before sending: expiries of at least a second,
  at least one key or value where the command needs one, counts of at
  least 1, score bounds in Redis syntax, SHA1 ids, no NaN.
- Integers go in decimal, floats in their shortest exact form (`+inf`
  and `-inf` for the infinities; a whole number without a fraction, as
  Redis before 6.0 requires for blocking timeouts).

## Consequences

### Positive

- One implementation; phpredis and Predis give the same results, which
  the end-to-end check compares command by command.
- Every behaviour is testable against recorded protocol traffic.

### Negative

- The client re-implements reply decoding the drivers already have.

## Alternatives Considered

- **Fix each driver's wrapper:** two implementations of 120 commands to
  keep in agreement, with the prefix in two places.

## References

- Redis protocol specification (RESP2); Redis command reference;
  ADR-003; ADR-014; ADR-015.
