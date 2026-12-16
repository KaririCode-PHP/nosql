<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;
use Throwable;

// ── Exception: CommandFailedException ────────────────────────────────
// The store answered a command with an error (6220, 6260, 6300).
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised when the server answers with an error reply: a value of the
 * wrong type, a number out of range, an unknown command, a failing Lua
 * script. Both drivers report it the same way, instead of the false and
 * the 0 the 4.0.0 tarball cast such replies to. The message names the
 * command and the error kind, the reply's first word when it is an
 * upper-case code (`WRONGTYPE`, `BUSYGROUP`, `NOSCRIPT`); the server's
 * text stays out of it, since it can repeat keys and arguments (the
 * first arguments of a command the server does not know, the key of a
 * NOGROUP reply), and is kept in `$reply` (Spec V4.3.3 E-047). For
 * MongoDB (6220), a command the server refused with an error code, named
 * in the message with `$serverCode`, or a failure of the driver itself.
 * For a search request (6300), the HTTP status, in `$serverCode`, and the
 * error's type (`parsing_exception`), in `$errorType`, name it; the
 * server's reason, which can quote the query, stays in `$reply`.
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
 *         $redis->incr('name');
 *     } catch (CommandFailedException $e) {
 *         $e->reply; // 'ERR value is not an integer or out of range'
 *     }
 *
 * References: ADR-006; ADR-012; Redis protocol specification, simple
 * errors; Spec V4.3.3 E-047.
 *
 * @api
 */
final class CommandFailedException extends RuntimeException implements NoSqlException
{
    public private(set) string $command = '';

    public private(set) string $reply = '';

    /** The MongoDB error code (`code`), or the HTTP status of a search request; 0 for a key-value error reply. */
    public private(set) int $serverCode = 0;

    /** The type of a search error (`parsing_exception`), empty for the other families. */
    public private(set) string $errorType = '';

    public static function forReply(string $command, string $reply): self
    {
        $kind = preg_match(pattern: '/\A[A-Z][A-Z0-9_]{0,31}(?= |\z)/', subject: $reply, matches: $match) === 1 ? " of kind {$match[0]}" : '';
        $error = new self(NoSqlCode::CommandFailed, "{$command} failed: the server answered with an error reply{$kind}.");
        $error->command = $command;
        $error->reply = $reply;

        return $error;
    }

    /**
     * A MongoDB command the server refused: the error code (the previous
     * exception's) and its name go in the message, the server's text,
     * which may quote the document, stays in `$reply`.
     */
    public static function forServerError(string $command, string $codeName, Throwable $previous): self
    {
        $code = is_int($previous->getCode()) ? $previous->getCode() : 0;
        $name = preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,63}\z/', $codeName) === 1 ? " ({$codeName})" : '';
        $error = new self(
            errorCode: NoSqlCode::DocumentCommandFailed,
            message: "{$command} failed: the server answered with error {$code}{$name}.",
            previous: $previous,
        );
        $error->command = $command;
        $error->reply = $previous->getMessage();
        $error->serverCode = $code;

        return $error;
    }

    /**
     * A search request the server refused: the HTTP status and the
     * error's type go in the message; the reason, which can quote the
     * query, stays in `$reply`.
     */
    public static function forSearchError(string $command, int $status, string $errorType, string $reply): self
    {
        $type = preg_match('/\A[a-z][a-z0-9_]{0,99}\z/', $errorType) === 1 ? " ({$errorType})" : '';
        $error = new self(NoSqlCode::SearchRequestFailed, "{$command} failed: the server answered {$status}{$type}.");
        $error->command = $command;
        $error->reply = $reply;
        $error->serverCode = $status;
        $error->errorType = $type === '' ? '' : $errorType;

        return $error;
    }

    /** A failure of the MongoDB driver or library that names no server error: a stream, a session, a file. */
    public static function forDriverError(string $command, Throwable $previous): self
    {
        $error = new self(
            errorCode: NoSqlCode::DocumentCommandFailed,
            message: "{$command} failed in the MongoDB driver.",
            previous: $previous,
        );
        $error->command = $command;
        $error->reply = $previous->getMessage();

        return $error;
    }
}
