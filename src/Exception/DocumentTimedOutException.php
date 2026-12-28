<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\DeadlineExceededException;
use Throwable;

// ── Exception: DocumentTimedOutException ─────────────────────────────
// A MongoDB operation past its time limit (code 6224).
// ─────────────────────────────────────────────────────────────────────

/**
 * A MongoDB query or command that ran past its time limit (`maxTimeMS`) on
 * the server.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract DeadlineExceeded failure, code NS_6224
 * (NoSqlCode::OperationTimedOut). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * OperationTimedOutException, so a catch of that name takes it with the
 * other failures of its block.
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
 * use KaririCode\NoSql\Exception\DocumentTimedOutException;
 * use KaririCode\NoSql\Exception\NoSqlCode;
 *
 * // what find() raises when the query outlives its maxTimeMs
 * $error = DocumentTimedOutException::forCommand('find', new RuntimeException('MaxTimeMSExpired'));
 *
 * assert($error->command === 'find' && $error->errorCode === NoSqlCode::OperationTimedOut);
 * ```
 *
 * References: ADR-017; MongoDB maxTimeMS; KaririCode Specification 4.8.1
 * §8.4; ADR-006, ADR-022.
 *
 * @api
 */
final class DocumentTimedOutException extends DeadlineExceededException implements OperationTimedOutException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: NoSqlCode::OperationTimedOut, message: $message, previous: $previous);
    }

    public static function forCommand(string $command, Throwable $previous): self
    {
        $failure = new self($command . ' ran past its time limit on the server.', $previous);
        $failure->command = $command;

        return $failure;
    }
}
