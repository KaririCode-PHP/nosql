<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;
use KaririCode\NoSql\ValueObject\BulkWriteResult;
use Throwable;

// ── Exception: BulkWriteFailedException ──────────────────────────────
// Operations of a bulk write the server refused (code 6223).
// ─────────────────────────────────────────────────────────────────────

/**
 * Operations of `insertMany()` or `bulkWrite()` that the server refused;
 * `$result` counts what took effect and `$failures` holds the error code
 * of each refused operation by its position.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Runtime failure, code NS_6223
 * (NoSqlCode::BulkWriteFailed). Its private constructor fixes the code;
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
 * use KaririCode\NoSql\Exception\BulkWriteFailedException;
 * use KaririCode\NoSql\ValueObject\BulkWriteResult;
 *
 * // what a client raises when insertMany() repeats a unique e-mail; the driver's error is the previous one
 * $counts = new BulkWriteResult(insertedCount: 1, matchedCount: 0, modifiedCount: 0, deletedCount: 0, upsertedCount: 0);
 * $error = BulkWriteFailedException::forFailures('insertMany', $counts, [1 => 11000], new RuntimeException('E11000'));
 *
 * assert($error->result?->insertedCount === 1);
 * assert($error->failures === [1 => 11000]);
 * ```
 *
 * References: ADR-017; KaririCode Specification 4.8.1 §8.4; ADR-006,
 * ADR-022.
 *
 * @api
 */
final class BulkWriteFailedException extends RuntimeException implements NoSqlException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    /** What took effect before the server refused the others. */
    public private(set) ?BulkWriteResult $result = null;

    /** @var array<int, int> the error code of each refused operation, by its position */
    public private(set) array $failures = [];

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: NoSqlCode::BulkWriteFailed, message: $message, previous: $previous);
    }

    /** @param array<int, int> $failures the error code of each refused operation, by its position */
    public static function forFailures(string $command, BulkWriteResult $result, array $failures, Throwable $previous): self
    {
        $count = count($failures);
        $failure = new self("{$command} failed for {$count} of its operations; the counts of the result say what took effect.", $previous);
        $failure->command = $command;
        $failure->result = $result;
        $failure->failures = $failures;

        return $failure;
    }
}
