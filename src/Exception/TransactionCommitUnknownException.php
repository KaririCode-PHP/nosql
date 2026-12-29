<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;
use Throwable;

// ── Exception: TransactionCommitUnknownException ─────────────────────
// A commit the server did not confirm (code 6225).
// ─────────────────────────────────────────────────────────────────────

/**
 * A MongoDB transaction that ran but whose commit the server did not
 * confirm after the retries: it may or may not have been applied.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Runtime failure, code NS_6225
 * (NoSqlCode::TransactionCommitUnknown). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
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
 * ```php
 * use KaririCode\NoSql\Exception\NoSqlCode;
 * use KaririCode\NoSql\Exception\TransactionCommitUnknownException;
 *
 * // what transaction() raises when the commit is not confirmed after the retries
 * $error = TransactionCommitUnknownException::afterRetries(new RuntimeException('no reply'));
 *
 * assert($error->errorCode === NoSqlCode::TransactionCommitUnknown);
 * ```
 *
 * References: ADR-019; MongoDB UnknownTransactionCommitResult; KaririCode
 * Specification 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
final class TransactionCommitUnknownException extends RuntimeException implements TransactionException
{
    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: NoSqlCode::TransactionCommitUnknown, message: $message, previous: $previous);
    }

    public static function afterRetries(Throwable $previous): self
    {
        return new self('The transaction ran, but MongoDB did not confirm its commit after the retries; it may or may not have been applied.', $previous);
    }
}
