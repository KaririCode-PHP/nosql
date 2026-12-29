<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;
use Throwable;

// ── Exception: WriteConcernException ─────────────────────────────────
// A write concern the members did not acknowledge (code 6222).
// ─────────────────────────────────────────────────────────────────────

/**
 * A write that took effect on the primary, but whose write concern the
 * members did not acknowledge in time.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Runtime failure, code NS_6222
 * (NoSqlCode::WriteConcernFailed). Its private constructor fixes the code;
 * each named constructor states one rule.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Exception\WriteConcernException;
 *
 * // what a write raises when the other members do not acknowledge it in time
 * $cause = new RuntimeException('wtimeout');
 * $error = WriteConcernException::forCommand('insertOne', 64, 'waiting for replication timed out', $cause);
 *
 * assert($error->serverCode === 64 && $error->command === 'insertOne');
 * ```
 *
 * References: ADR-018; MongoDB write concern; KaririCode Specification
 * 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
final class WriteConcernException extends RuntimeException implements NoSqlException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    /** The server's text, which can repeat keys, ids and arguments; never part of the message. */
    public private(set) string $reply = '';

    /** The server's error code of the write concern error. */
    public private(set) int $serverCode = 0;

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: NoSqlCode::WriteConcernFailed, message: $message, previous: $previous);
    }

    public static function forCommand(string $command, int $serverCode, string $reply, Throwable $previous): self
    {
        $failure = new self($command . ' ran on the primary, but its write concern failed with error ' . $serverCode . '; the write may still replicate.', $previous);
        $failure->command = $command;
        $failure->serverCode = $serverCode;
        $failure->reply = $reply;

        return $failure;
    }
}
