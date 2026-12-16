<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ProtocolException;
use Throwable;

// ── Exception: UnexpectedReplyException ──────────────────────────────
// A reply does not have the shape its command returns (6228, 6261).
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised when a reply does not have the shape the Redis command
 * reference gives for its command: a list where an integer belongs, a
 * score that is not a number. It points at a server that is not
 * Redis-compatible for that command, or at a driver that changed its
 * replies; the client stops instead of casting the reply. For MongoDB
 * (6228), a document that does not come back as an array, which the type
 * map of the connection guarantees unless something replaced it.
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
 *         $redis->zScore('ranking', 'ana');
 *     } catch (UnexpectedReplyException $e) {
 *         // the store answered with something other than a score or nil
 *     }
 *
 * References: ADR-012; Redis command reference, "RESP2 Reply".
 *
 * @api
 */
final class UnexpectedReplyException extends ProtocolException implements NoSqlException
{
    public static function forCommand(string $command, string $expected, mixed $reply): self
    {
        return new self(
            NoSqlCode::UnexpectedReply,
            "The reply to {$command} is not {$expected}: it is " . self::describe($reply) . '.',
        );
    }

    public static function forDocument(string $command, string $expected, mixed $reply): self
    {
        return new self(
            NoSqlCode::UnexpectedDocumentReply,
            "The reply to {$command} is not {$expected}: it is " . self::describe($reply) . '.',
        );
    }

    public static function forSearch(string $command, string $expected, mixed $reply, ?Throwable $previous = null): self
    {
        return new self(
            errorCode: NoSqlCode::UnexpectedSearchReply,
            message: "The reply to {$command} is not {$expected}: it is " . self::describe($reply) . '.',
            previous: $previous,
        );
    }

    private static function describe(mixed $reply): string
    {
        return match (true) {
            is_string($reply) => 'a string of ' . strlen($reply) . ' bytes',
            is_array($reply) => 'an array of ' . count($reply) . ' elements',
            default => get_debug_type($reply),
        };
    }
}
