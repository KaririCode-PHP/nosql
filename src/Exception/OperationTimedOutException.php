<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

// ── Exception: OperationTimedOutException ────────────────────────────
// An operation past its time limit (codes 6224, 6303).
// ─────────────────────────────────────────────────────────────────────

/**
 * A MongoDB operation or a search request that ran past its time limit on
 * the server.
 *
 * Implemented by the final failures DocumentTimedOutException (NS_6224),
 * SearchTimedOutException (NS_6303). Since 6.0.0 it is an interface: each
 * failure is its own final class (ADR-022), and a catch of this name keeps
 * working.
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
 *     try { $documents->find('orders', $filter, $options); } catch (OperationTimedOutException $e) { return []; }
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
interface OperationTimedOutException extends NoSqlException
{
    /** The command, as the package names it. */
    public string $command { get; }
}
