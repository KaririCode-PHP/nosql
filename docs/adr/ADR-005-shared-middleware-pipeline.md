# ADR-005: Shared Middleware Pipeline

## Status

Superseded by ADR-013 — V4.0.0

## Date

2026-12-06 (first written 2026-03-08 for the 4.0.0 tarball)

## Context

The tarball declared a middleware pipeline shared by the three families:
Logging, Profiling, Prefix, Retry and CircuitBreaker middleware, each
wrapping a `NoSqlDriver`. That contract exposed only `getName()`; every
operation went through the clients, which never passed through a
middleware, so none of them saw a command. The tarball's own review had
already made PrefixMiddleware throw on construction, because tenants
relying on it had no isolation at all.

### Prior Art

- kariricode/database dispatches PSR-14 events from the connection every
  statement passes through.

## Decision

- The pipeline is withdrawn. Observability attaches where every command
  passes, RedisKeyValueClient, as PSR-14 events (ADR-013); the prefix
  belongs to the client (ADR-015); retries are not automatic, because
  only the caller knows whether a command may run twice.

## Consequences

### Positive

- What looked like logging, profiling and isolation is now real or
  absent, never apparent.

### Negative

- Applications that wrote their own middleware for the tarball's
  contract listen to events instead.

## Alternatives Considered

- **Wrap the clients instead of the drivers:** a decorator per family
  and per command group, re-implementing 120 methods each time.

## References

- ADR-013; ADR-015; kariricode/database ADR-013 (connection events).
