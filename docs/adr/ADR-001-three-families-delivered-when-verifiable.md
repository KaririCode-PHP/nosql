# ADR-001: Three Families, Each Released When It Can Be Verified

## Status

Accepted — V4.0.0 (amends the 4.0.0 tarball's three-family decision);
the Document family returned in V4.1.0 (ADR-017), the Search family in
V4.2.0 (ADR-020)

## Date

2026-12-06

## Context

The 4.0.0 tarball (March 2026) split non-relational stores into three
families with their own contracts, Document (MongoDB), Key-Value
(Redis, Valkey) and Search (Elasticsearch, OpenSearch), sharing the
connection lifecycle, a middleware layer and the exceptions. The split
holds: the query models of the families have little in common, and one
contract for all of them would leak at every method. What did not hold
was the code: 77 files, one test file, and wrappers whose behaviour was
never run against a server (ADR-012 lists what failed once it was).

Where the gates run there is a Redis server and both Redis drivers, but
no MongoDB, Elasticsearch or OpenSearch server, so only the Key-Value
family can be checked end to end the way kariricode/database was
checked against PostgreSQL.

### Prior Art

- Sadalage and Fowler, *NoSQL Distilled* (2012): aggregate-oriented and
  search stores answer different queries; one API for all of them hides
  what each does well.
- kariricode/database and kariricode/tenancy: each driver or hook is
  verified against a real server before it is released.

## Decision

- The three families stay the architecture: separate contracts, one
  package, one error block (NS 6200–6399) with ranges kept for each
  family.
- 4.0.0 ships the shared core (NoSqlConnection, ConnectionRegistry,
  the exceptions, the events) and the Key-Value family, verified end to
  end against Redis 7 with phpredis and with Predis.
- The Document and Search families return in later minor releases, each
  when it can be verified against its server; their decisions (ADR-004,
  ADR-007, ADR-010) wait with them.
- 4.1.0: the Document family, verified against MongoDB 9.0.9 as a
  replica set (ADR-017, ADR-018, ADR-019).
- 4.2.0: the Search family, verified against Elasticsearch 9.6.0 and
  OpenSearch 3.10.1 (ADR-020, ADR-021). All three families are
  released.

## Consequences

### Positive

- Everything 4.0.0 offers has run against a real server, both drivers.
- The families that come later fit the core without breaking it.

### Negative

- Applications that needed MongoDB or Elasticsearch used their clients
  directly until those families were released (4.1.0 and 4.2.0).

## Alternatives Considered

- **Ship all three families from the tarball:** their wrappers had
  defects of the kinds found in the Key-Value family (wrong write
  concern values for MongoDB, a bulk accumulator that counted actions
  wrong), and nothing here could show they work.
- **A package per family:** three repositories, three releases and the
  shared core duplicated or split into a fourth package.

## References

- SPEC-001 §1 and §2; ADR-012; Sadalage and Fowler, *NoSQL Distilled*,
  Addison-Wesley, 2012.
