# ADR-007: Aggregation Pipeline Builder

## Status

Accepted — V4.1.0 (ADR-017): the official library's builder, no builder
of the package's own

## Date

2026-12-06 (first written 2026-03-08 for the 4.0.0 tarball)

## Context

The tarball's Document family wrapped mongodb/mongodb and added an
AggregationPipelineBuilder producing pipeline stages as arrays. The
family was never run against a server; the review of 2026-12-06 found
its write concern enum sending `"journal"` and `"0"` as `w` values,
which MongoDB reads as tag sets and rejects, and `findOne()` declared
to return an array while a non-array type map returned objects.

### Prior Art

- mongodb/mongodb 2: `MongoDB\Builder` for aggregation stages in the
  official library.

## Decision

- The Document family is not part of 4.0.0. When it returns, it builds
  on the official library's own builder where that covers the stages,
  and is verified against MongoDB.
- 4.1.0: `DocumentClient::aggregate()` takes the stages as arrays or as
  a `MongoDB\Builder\Pipeline`; both run against MongoDB 9.0.9 in the
  integration suite (`anAggregationTakesArraysOrTheLibrarysBuilder`).

## Consequences

### Positive

- No unverified MongoDB wrapper ships.

### Negative

- Applications use mongodb/mongodb directly meanwhile.

## Alternatives Considered

- **Fix the tarball's builder and ship it alone:** it would duplicate
  the official library's builder.

## References

- ADR-001; MongoDB aggregation pipeline reference; write concern
  specification.
