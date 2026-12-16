<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\DeadlineExceededException;
use Throwable;

// ── Exception: OperationTimedOutException ────────────────────────────
// MongoDB stopped an operation at its time limit (6224).
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised when the server ends a query, an aggregation or a command
 * because it ran past its `maxTimeMS` (error 50, MaxTimeMSExpired). The
 * family is DeadlineExceeded: a narrower filter, an index or a longer
 * limit may help; trying the same thing again rarely does.
 *
 * Preconditions: built only through the named constructor.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $mongo->find('events', $filter, new FindOptions(maxTimeMs: 200));
 *     } catch (OperationTimedOutException $e) {
 *         // [NS_6224] find ran past its time limit on the server.
 *     }
 *
 * References: ADR-006; ADR-017; MongoDB manual, "maxTimeMS".
 *
 * @api
 */
final class OperationTimedOutException extends DeadlineExceededException implements NoSqlException
{
    public private(set) string $command = '';

    public static function forCommand(string $command, Throwable $previous): self
    {
        $error = new self(
            errorCode: NoSqlCode::OperationTimedOut,
            message: "{$command} ran past its time limit on the server.",
            previous: $previous,
        );
        $error->command = $command;

        return $error;
    }
}
