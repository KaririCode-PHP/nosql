# ADR-004: Search DSL Builder

## Status

Deferred — kept for the Search family's release (ADR-001)

## Date

2026-12-06 (first written 2026-03-08 for the 4.0.0 tarball)

## Context

The tarball's Search family wrapped elastic/elasticsearch-php and
opensearch-php and added a fluent SearchQueryBuilder that produced the
Elasticsearch query DSL as arrays, with index templates, aliases, a
bulk accumulator and scroll cursors around it. None of it ran against a
server, and the review of 2026-12-06 found the bulk accumulator counting
two lines per delete action, so its thresholds flushed at the wrong
sizes.

### Prior Art

- elastic/elasticsearch-php 8 and opensearch-php 2 take the DSL as
  arrays; Elastica and ONGR's DSL builder add typed builders on top.

## Decision

- The Search family is not part of 4.0.0. When it returns, the builder
  produces plain DSL arrays the official clients accept, and every
  operation is verified against Elasticsearch and OpenSearch.

## Consequences

### Positive

- Nothing unverified ships under the package's name.

### Negative

- Applications use the official clients directly meanwhile.

## Alternatives Considered

- **Ship the tarball's builder alone:** without the client it builds for,
  it would be a second DSL to learn with nothing to run it.

## References

- ADR-001; Elasticsearch Query DSL reference; SPEC-001 §2.
