# ADR-013: Command Events Instead of Middleware

## Status

Accepted — V4.0.0

## Date

2026-12-06

## Context

The tarball's middleware never saw a command (ADR-005), its
ObservabilityBridge recorded nothing (it required events to have
`__toString()`, which none had), and its events were never dispatched.
Its DataStoreEvent marker claimed to be shared with kariricode/database
but lived in another namespace.

### Prior Art

- kariricode/database dispatches PSR-14 events (QueryExecuted and the
  connection and transaction events) from its connection.

## Decision

- RedisKeyValueClient takes an optional PSR-14 dispatcher and reports
  each command it sends: CommandExecuted (name and milliseconds) when
  the store answered, CommandFailed (name, milliseconds and the
  exception) before the exception reaches the caller.
- Events carry no key and no value, so listeners that log or meter them
  cannot leak data.
- No marker is shared with kariricode/database yet: a shared marker
  belongs in kariricode/contract, where both packages can implement it.

## Consequences

### Positive

- Logging, slow-command warnings and metrics attach without wrapping
  the client.

### Negative

- Listeners cannot see which key was slow; the command name is the
  limit, by design.

## Alternatives Considered

- **PSR-3 logging inside the client:** fixes one use; events serve
  logging, metrics and tracing.

## References

- PSR-14; kariricode/database ADR-013; ADR-005.
