<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

// ── Exception: TransactionException ──────────────────────────────────
// A transaction that did not complete as asked (codes 6225, 6262, 6263).
// ─────────────────────────────────────────────────────────────────────

/**
 * A transaction that did not complete as asked: a Redis command that
 * failed inside EXEC, a watched key that changed, a MongoDB commit the
 * server did not confirm.
 *
 * Implemented by the final failures TransactionAbortedException (NS_6263),
 * TransactionCommitUnknownException (NS_6225), TransactionFailedException
 * (NS_6262). Since 6.0.0 it is an interface: each failure is its own final
 * class (ADR-022), and a catch of this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try { $client->transaction($commands); } catch (TransactionException $e) { $log->warning($e->getMessage()); }
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
interface TransactionException extends NoSqlException {}
