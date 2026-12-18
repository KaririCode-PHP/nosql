<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;

// ── Exception: TransactionAbortedException ───────────────────────────
// A transaction a watched key stopped (code 6263).
// ─────────────────────────────────────────────────────────────────────

/**
 * A Redis transaction that did not run because a watched key changed
 * before EXEC.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Runtime failure, code NS_6263
 * (NoSqlCode::TransactionAborted). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * TransactionException, so a catch of that name takes it with the other
 * failures of its block.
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
 *     $client->transaction($commands);   // TransactionAbortedException NS_6263 after WATCH saw a change
 *
 * References: ADR-016; Redis WATCH; KaririCode Specification 4.8.1 §8.4;
 * ADR-006, ADR-022.
 *
 * @api
 */
final class TransactionAbortedException extends RuntimeException implements TransactionException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: NoSqlCode::TransactionAborted, message: $message);
    }

    public static function watchedKeyChanged(): self
    {
        return new self('The transaction did not run: a watched key changed before EXEC.');
    }
}
