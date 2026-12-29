<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ConflictException;
use Throwable;

// ── Exception: DuplicateKeyException ─────────────────────────────────
// A write that would repeat a unique value (code 6221).
// ─────────────────────────────────────────────────────────────────────

/**
 * A MongoDB write that would repeat a value of a unique index; the server
 * text that quotes the value stays in `$reply`.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Conflict failure, code NS_6221
 * (NoSqlCode::DuplicateKey). Its private constructor fixes the code; each
 * named constructor states one rule.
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
 * use KaririCode\NoSql\Exception\DuplicateKeyException;
 *
 * // what insertOne() raises for a second user with the same unique e-mail
 * $error = DuplicateKeyException::forCommand('insertOne', 'E11000 duplicate key', new RuntimeException('E11000'));
 *
 * assert($error->command === 'insertOne' && $error->reply === 'E11000 duplicate key');
 * ```
 *
 * References: ADR-017; MongoDB error code 11000; KaririCode Specification
 * 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
final class DuplicateKeyException extends ConflictException implements NoSqlException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    /** The server's text, which can repeat keys, ids and arguments; never part of the message. */
    public private(set) string $reply = '';

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: NoSqlCode::DuplicateKey, message: $message, previous: $previous);
    }

    public static function forCommand(string $command, string $reply, Throwable $previous): self
    {
        $failure = new self($command . ' failed: the write would repeat a value of a unique index.', $previous);
        $failure->command = $command;
        $failure->reply = $reply;

        return $failure;
    }
}
