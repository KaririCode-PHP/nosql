# ADR-017: The Document Family over the Official Library

## Status

Accepted — V4.1.0 (resolves ADR-001 for the Document family, ADR-007
and ADR-010)

## Date

2026-12-16

## Context

ADR-001 kept the Document family out of 4.0.0 until it could be
verified against MongoDB. The 4.0.0 tarball's version wrapped
mongodb/mongodb in a client, a collection class and a cursor; it was
never run, and the review of 2026-12-06 found a write concern enum that
sent `"journal"` and `"0"` as `w` values (MongoDB reads both as tag
sets and refuses them), `findOne()` declared to return an array while
its type map returned objects, and messages that interpolated document
ids.

The gates can now run a MongoDB 9.0.9 server as a one-node replica set
(the official archive, checked against its SHA-256, on 127.0.0.1), with
test commands on, so the `failCommand` fail point can make the server
fail any command on demand: a transient transaction error, an unknown
commit result, a closed socket, a refused index listing. Every failure
the family maps can therefore be produced by the server itself, not by
a double.

### Prior Art

- MongoDB Driver specifications: "CRUD", "Retryable Writes", "Retryable
  Reads", "Transactions", "Convenient API for Transactions", "GridFS".
- mongodb/mongodb 2.x: `MongoDB\Collection`, `MongoDB\Database`,
  `MongoDB\Builder` (aggregation stages), `MongoDB\GridFS\Bucket`,
  `MongoDB\with_transaction()`.
- ADR-002 (this package): method names mirror the store's own.

## Decision

- `Contract\Document\DocumentClient` names its operations as the CRUD
  specification does (`insertOne`, `updateMany`, `findOneAndUpdate`,
  `countDocuments`, …), plus indexes, collections, `runCommand()` and
  `transaction()`; `Contract\Document\DocumentConnection` adds the
  database and sessions to NoSqlConnection.
- `Document\MongoDocumentClient` is the only implementation. It calls
  the official library on the connection's database and does not speak
  the wire protocol itself; ext-mongodb and mongodb/mongodb (2.5 or
  later) are suggested, as the Redis drivers are.
- Documents come back as PHP arrays at every depth (the type map of
  `Driver\Document\MongoDbConnection`); BSON values (`ObjectId`,
  `UTCDateTime`, `Decimal128`) stay the library's objects. A field named
  by a decimal integer becomes an integer key, so documents are typed
  `array<array-key, mixed>`.
- `find()` and `aggregate()` return generators: the cursor opens when
  the loop starts and the driver fetches the following batches; a
  failure while iterating maps as any other.
- `aggregate()` takes the stages as arrays or the library's builder
  (`MongoDB\Builder\Pipeline` with its `Stage`, `Query` and
  `Expression` factories); the package has no builder of its own.
- GridFS is `Document\GridFsBucket` (upload, download, delete, rename,
  find), on the library's bucket.
- Names are checked before anything is sent: collection names (no `$`,
  no NUL, not `system.*`), the field of `distinct()`, bucket names, the
  index of `dropIndex()` (never `*` or `_id_`) and the command name of
  `runCommand()`.
- Every exception of the driver and the library becomes a coded
  exception of block 6220–6259 in one place (`Document\Failures`), with
  the original as the previous one, so its error labels stay readable;
  failures of the connection reuse 6200 and 6201.
- Each operation dispatches one CommandExecuted or CommandFailed event
  named after it (ADR-013); filters, documents and ids are never in an
  event or a message.

## Consequences

### Positive

- Every operation, failure code and retry of the family has run against
  MongoDB 9.0.9, including the failures only a fail point produces.
- Applications get the official library's wire protocol, pooling,
  retryable writes and reads, and BSON types, with coded failures and
  events added.

### Negative

- The family needs ext-mongodb and mongodb/mongodb; the suites need a
  replica set with test commands on.
- The fail points are global to the server, so the mutation gate runs
  one mutant at a time (`--threads=1`) and takes longer.
- Change streams and client-side field level encryption are not
  offered: they need their own decisions.

## Alternatives Considered

- **Return the library's `Collection` to the application:** no codes,
  no events, objects by default, and every application converts the
  library's exceptions itself.
- **Speak the wire protocol in the package:** a second driver to keep
  correct against every server release, for nothing the library lacks.
- **Restore the tarball's classes:** their defects (ADR-001) and three
  types where one client does.

## References

- ADR-001; ADR-002; ADR-006; ADR-007; ADR-010; ADR-013; ADR-018;
  ADR-019; SPEC-001 §4.
- MongoDB Driver specifications ("CRUD", "GridFS", "Retryable Writes",
  "Retryable Reads"); mongodb/mongodb 2 documentation; MongoDB Server
  documentation, "configureFailPoint" and the `failCommand` fail point.
