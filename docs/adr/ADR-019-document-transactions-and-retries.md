# ADR-019: Document Transactions and Retries

## Status

Accepted — V4.1.0

## Date

2026-12-16

## Context

A MongoDB transaction runs in a session: every operation must carry
it, the commit can fail in ways that are safe to retry, and the outcome
of a commit can stay unknown after a network failure. MongoDB labels
the two retryable cases: TransientTransactionError (the whole
transaction can run again) and UnknownTransactionCommitResult (the
commit can be sent again). The Convenient API for Transactions
specification gives drivers one function that runs a callback in a
transaction and retries both cases within 120 seconds;
mongodb/mongodb implements it as `MongoDB\with_transaction()`.

The package turns driver exceptions into its own (ADR-017), which hides
the labels from that function: a coded exception thrown by the work
would end the transaction instead of retrying it.

### Prior Art

- MongoDB Driver specifications: "Transactions", "Convenient API for
  Transactions".
- MongoDB manual, "Transactions" (replica sets and sharded clusters
  only; operations a transaction may not run).
- ADR-016: the Key-Value family's transactions report every outcome.

## Decision

- `transaction(callable(DocumentClient): T): T` starts a session, gives
  the work a client bound to it, and runs the work through
  `with_transaction()`; its result is returned after the commit.
- The bound client sends every operation in the session, reads
  included, so the work sees its own writes and nothing is visible
  outside before the commit.
- A failure of the package whose previous exception carries
  TransientTransactionError is handed back to `with_transaction()` as
  that previous exception, so the library aborts and runs the whole work
  again; the work must therefore be safe to run more than once.
- Any other exception the work throws, the application's own included,
  aborts the transaction and reaches the caller unchanged.
- A commit whose result stays unknown after the retries throws
  TransactionException 6225, saying it may or may not have been
  applied; a commit the server refuses maps as any failure (6220 with
  the server's code and name).
- Transactions do not nest: `transaction()` on a bound client throws
  ArgumentException 6226 before anything is sent.
- The session ends when `transaction()` returns or throws; a bound
  client kept past that point refuses every operation (6220), so no
  operation meant for the transaction runs outside it.
- Operations MongoDB does not allow in a transaction
  (`estimatedDocumentCount`, `listCollectionNames`, `dropCollection`)
  fail with the server's refusal (6220); the package does not run them
  outside the session.

## Consequences

### Positive

- The retries the specification requires happen, with the package's
  coded exceptions inside the work.
- Every outcome is reported: committed, aborted by the work, refused,
  unknown.

### Negative

- Transactions need a replica set or a sharded cluster; on a standalone
  server MongoDB refuses them.
- The work can run several times; side effects outside the database
  (mail, queues) belong after `transaction()` returns.

## Alternatives Considered

- **Expose `startTransaction()` and `commitTransaction()`:** every
  caller would write the retry loops of the specification, or skip them.
- **Retry inside each operation:** a transaction retries as a whole;
  one operation cannot.

## References

- ADR-016; ADR-017; SPEC-001 §4.4.
- MongoDB Driver specifications "Transactions" and "Convenient API for
  Transactions"; MongoDB manual, "Transactions" and "Production
  Considerations"; mongodb/mongodb `MongoDB\with_transaction()`.
