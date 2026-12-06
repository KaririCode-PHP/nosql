# ADR-010: MongoDB GridFS

## Status

Deferred — kept for the Document family's release (ADR-001)

## Date

2026-12-06 (first written 2026-03-08 for the 4.0.0 tarball)

## Context

The tarball wrapped `MongoDB\GridFS\Bucket` to store files over the
16 MB document limit, converting errors into DocumentException. It was
never run against a server, and its error messages interpolated file
ids without checking their type.

### Prior Art

- mongodb/mongodb GridFS Bucket; the GridFS specification.

## Decision

- GridFS returns with the Document family, verified against MongoDB.

## Consequences

### Positive

- No unverified file storage ships.

### Negative

- Applications use the official Bucket meanwhile.

## Alternatives Considered

- **Ship GridFS without the rest of the family:** it depends on the
  family's connection and database handling.

## References

- ADR-001; MongoDB GridFS specification.
