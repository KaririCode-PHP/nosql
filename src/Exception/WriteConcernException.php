<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;
use Throwable;

// ── Exception: WriteConcernException ─────────────────────────────────
// A MongoDB write ran on the primary, but its write concern failed (6222).
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised when the primary applied a write but could not satisfy its
 * write concern: too few members to acknowledge it, or the time limit
 * passed first. The write is not rolled back and may still replicate, so
 * the caller must not assume it failed; reading again tells. The
 * server's error code and name go in the message, its text in `$reply`.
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
 *         $mongo->insertOne('orders', $order);
 *     } catch (WriteConcernException $e) {
 *         // the order may exist: look it up before inserting it again
 *     }
 *
 * References: ADR-006; ADR-018; MongoDB manual, "Write Concern".
 *
 * @api
 */
final class WriteConcernException extends RuntimeException implements NoSqlException
{
    public private(set) string $command = '';

    public private(set) string $reply = '';

    public private(set) int $serverCode = 0;

    public static function forCommand(string $command, int $serverCode, string $reply, Throwable $previous): self
    {
        $error = new self(
            errorCode: NoSqlCode::WriteConcernFailed,
            message: "{$command} ran on the primary, but its write concern failed with error {$serverCode}; the write may still replicate.",
            previous: $previous,
        );
        $error->command = $command;
        $error->reply = $reply;
        $error->serverCode = $serverCode;

        return $error;
    }
}
