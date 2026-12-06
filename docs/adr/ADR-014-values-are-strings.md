# ADR-014: Values Are Strings; the Serializers Are Withdrawn

## Status

Accepted — V4.0.0

## Date

2026-12-06

## Context

The tarball's contract took `mixed` values and relied on phpredis's
serializer option to encode them; Predis had no serializer, so the same
call stored different bytes on each driver, and without a serializer
phpredis 6 wrote an array as the string "Array", without a warning. It
also shipped JSON, PHP and BSON serializers (`unserialize()` with
`allowed_classes` off) that nothing in the package used.

### Prior Art

- Redis strings are byte sequences; the protocol carries bulk strings.
- kariricode/serializer and kariricode/normalizer encode PHP values for
  storage and transport.

## Decision

- Values, fields and members are strings; counters are integers or
  floats. The application encodes structured values before writing,
  with kariricode/serializer or `json_encode()`.
- The serializers and the RedisSerializer enum are withdrawn; codes
  6350–6369 stay unused.

## Consequences

### Positive

- The same bytes on both drivers; no "Array" stored by accident; no
  `unserialize()` in the package.

### Negative

- Callers encode and decode structured values themselves.

## Alternatives Considered

- **A codec option on the client:** one more thing that differs per
  deployment and decides what a read returns; a decorator can add it.

## References

- Redis data types, "Strings"; ADR-012.
