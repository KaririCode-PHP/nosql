<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;

// ── Exception: TransactionException ──────────────────────────────────
// A MULTI/EXEC block did not run as a whole (6262, 6263).
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised when EXEC ran the queued commands but one of them failed, which
 * Redis does not roll back, or when EXEC ran none of them because a
 * watched key changed. The two cases need different recovery: after a
 * failure the other commands took effect; after an abort nothing did,
 * and the caller may read again and retry.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $redis->transaction(new Command('INCR', [new Key('stock')]));
 *     } catch (TransactionException $e) {
 *         $retry = $e->errorCode === NoSqlCode::TransactionAborted;
 *     }
 *
 * References: ADR-016; Redis documentation, "Transactions".
 *
 * @api
 */
final class TransactionException extends RuntimeException implements NoSqlException
{
    public static function commandFailed(int $queued, CommandFailedException $previous): self
    {
        return new self(
            errorCode: NoSqlCode::TransactionFailed,
            message: "A command queued in the transaction failed; EXEC ran the other commands of the {$queued}, and Redis does not roll them back.",
            previous: $previous,
        );
    }

    public static function aborted(): self
    {
        return new self(NoSqlCode::TransactionAborted, 'The transaction did not run: a watched key changed before EXEC.');
    }
}
