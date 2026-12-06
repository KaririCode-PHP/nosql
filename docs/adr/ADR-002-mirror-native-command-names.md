# ADR-002: Method Names Mirror the Redis Commands

## Status

Accepted — V4.0.0 (amended from the 4.0.0 tarball)

## Date

2026-12-06

## Context

The tarball's key-value contract took phpredis's method names (`hGetAll`,
`zRangeByScore`, `xReadGroup`) so that code written for phpredis reads
the same, and its arguments followed each driver. Typed results and
coded errors (ADR-006, ADR-012) change the shapes, not the names.

### Prior Art

- phpredis and Predis name methods after commands; the Redis command
  reference documents each command's arguments and reply.

## Decision

- One method per command, named after it in phpredis's casing; the
  commands of a kind are grouped in narrow interfaces (KeyCommands,
  StringCommands, HashCommands, ListCommands, SetCommands,
  SortedSetCommands, StreamCommands, ScriptCommands, ServerCommands)
  that KeyValueClient joins, so code can depend on the group it uses.
- Where one command returns different shapes depending on a flag, the
  flag becomes its own method: `zRange()` and `zRangeWithScores()`.
- Values Redis keeps as strings are strings (ADR-014); counters are
  `int`, scores `float` (with `INF`), flags `bool`, maps PHP arrays.
- Options Redis takes together are values: Limit, StreamTrim,
  Consumer, StreamReadOptions, PendingRange; enums for keywords
  (ListPosition, Aggregate). They also keep every method at four
  parameters or fewer (Spec V4.3.3 §13).
- Commands the typed API lacks go through `execute(Command)`, under the
  client's prefix.

## Consequences

### Positive

- The command reference documents the methods; names are familiar.
- Every method has one return type.

### Negative

- Calls with options read differently from phpredis
  (`new Limit(0, 10)` for `['limit' => [0, 10]]`).

## Alternatives Considered

- **Fluent builders per command:** more code than the commands
  themselves, and further from the reference.
- **One `command()` method:** loses the types; it remains as
  `execute()` for what the typed API lacks.

## References

- Redis command reference; phpredis API; Spec V4.3.3 §13; ADR-012.
