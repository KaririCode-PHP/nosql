# ADR-004: Search DSL Builder

## Status

Resolved — V4.2.0: no builder; the DSL stays arrays (ADR-020)

## Date

2026-12-16 (deferred 2026-12-06; first written 2026-03-08 for the 4.0.0
tarball)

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
- 4.2.0 (the resolution): the family returns without a builder. Its
  client speaks the REST APIs itself (ADR-020), and every body is the
  array the API documents, sent as a JSON object. The DSL is the
  servers' own, documented and versioned by them; a builder would be a
  second language to learn and to keep up with two servers, and the
  arrays already carry every query, aggregation and option. Bulk
  requests count the items of the answer by result instead of
  accumulating lines.

## Consequences

### Positive

- Nothing unverified ships under the package's name.

### Negative

- Applications used the official clients directly until 4.2.0.
- Without a builder, a typo in a query clause is found by the server
  (400 `parsing_exception`, 6300), not by static analysis.

## Alternatives Considered

- **Ship the tarball's builder alone:** without the client it builds for,
  it would be a second DSL to learn with nothing to run it.

## References

- ADR-001; ADR-020; Elasticsearch Query DSL reference; SPEC-001 §5.
