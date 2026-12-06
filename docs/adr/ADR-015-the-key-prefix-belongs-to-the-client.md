# ADR-015: The Key Prefix Belongs to the Client

## Status

Accepted — V4.0.0

## Date

2026-12-06

## Context

In the tarball the prefix was a connection parameter, applied by each
driver's option: phpredis's `OPT_PREFIX`, Predis's `prefix`. Both skip
raw commands, so some stream commands ran unprefixed on Predis
(ADR-012), and one connection could serve only one prefix. Tenants
isolated by prefix (kariricode/tenancy's cache scope) need the prefix
on every key and nothing that reaches past it.

### Prior Art

- kariricode/tenancy CacheTenantBridge: clear() refused in tenant scope,
  because it would remove the other tenants' entries.

## Decision

- RedisKeyValueClient takes the prefix (at most 256 bytes, no spaces or
  control characters) and puts it in front of every Key argument, of
  every key of the typed commands, of Lua KEYS and of channel names; it
  strips it from the keys replies return (SCAN, BLPOP, XREAD) and
  reports a key outside it as an unexpected reply.
- SCAN matches the prefix literally: its glob characters are escaped.
- DBSIZE and FLUSHDB reach every key of the database and are refused
  under a prefix (ArgumentException 6265).
- Several clients with different prefixes can share one connection.

## Consequences

### Positive

- The same keyspace on both drivers, for every command, streams
  included.

### Negative

- Lua scripts can still name keys outside the prefix in their body;
  they are application code (SECURITY.md).

## Alternatives Considered

- **Keep the drivers' prefix options:** they skip raw commands, and each
  driver applies them to a different set of commands.

## References

- ADR-012; kariricode/tenancy ADR-006; Redis command SCAN (MATCH
  patterns); OWASP ASVS 5.0 V8.4.1.
