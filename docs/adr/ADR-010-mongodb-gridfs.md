# ADR-010: MongoDB GridFS

## Status

Accepted — V4.1.0 (`Document\GridFsBucket`, ADR-017)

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
- 4.1.0: `GridFsBucket` uploads from a stream and returns the new id,
  downloads to a stream, deletes, renames and lists the file documents
  over the library's bucket; a missing id throws FileNotFoundException
  (6227), and messages never carry the id or the file name.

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
