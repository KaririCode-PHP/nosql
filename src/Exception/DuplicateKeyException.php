<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ConflictException;
use Throwable;

// ── Exception: DuplicateKeyException ─────────────────────────────────
// A MongoDB write would repeat a value of a unique index (6221).
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised when MongoDB refuses an insert, an update, an upsert or a
 * replacement with error 11000: the document would give a unique index a
 * value it already holds. The family is Conflict, as for a version that
 * changed underneath: the request is sound, the data disagrees. The
 * server's text, which quotes the repeated value, stays in `$reply` and
 * out of the message.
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
 *         $mongo->insertOne('users', ['email' => 'ana@example.com']);
 *     } catch (DuplicateKeyException $e) {
 *         // [NS_6221] insertOne failed: the write would repeat a value of a unique index.
 *     }
 *
 * References: ADR-006; ADR-017; MongoDB error code 11000 (DuplicateKey).
 *
 * @api
 */
final class DuplicateKeyException extends ConflictException implements NoSqlException
{
    public private(set) string $command = '';

    public private(set) string $reply = '';

    public static function forCommand(string $command, string $reply, Throwable $previous): self
    {
        $error = new self(
            errorCode: NoSqlCode::DuplicateKey,
            message: "{$command} failed: the write would repeat a value of a unique index.",
            previous: $previous,
        );
        $error->command = $command;
        $error->reply = $reply;

        return $error;
    }
}
