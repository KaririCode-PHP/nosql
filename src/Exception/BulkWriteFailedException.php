<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;
use KaririCode\NoSql\ValueObject\BulkWriteResult;
use Throwable;

// ── Exception: BulkWriteFailedException ──────────────────────────────
// Some writes of a bulk write failed; the others took effect (6223).
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised when MongoDB ran a bulk write but refused some of its
 * operations: an ordered write stops at the first refusal, an unordered
 * one goes on. `$result` counts what took effect; `$failures` lists, by
 * the position of the operation in the list given, the server's error
 * code of each refusal. A duplicate key inside a bulk write lands here
 * with code 11000, not as DuplicateKeyException, so the counts are kept.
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
 *         $mongo->bulkWrite('users', $operations, ordered: false);
 *     } catch (BulkWriteFailedException $e) {
 *         $inserted = $e->result->insertedCount;
 *         $refused = array_keys($e->failures); // positions in $operations
 *     }
 *
 * References: ADR-006; ADR-017; MongoDB CRUD specification, "Bulk Write".
 *
 * @api
 */
final class BulkWriteFailedException extends RuntimeException implements NoSqlException
{
    public private(set) string $command = '';

    public private(set) ?BulkWriteResult $result = null;

    /** @var array<int, int> position of the operation => the server's error code */
    public private(set) array $failures = [];

    /**
     * @param array<int, int> $failures position of the operation => the server's error code
     */
    public static function forFailures(string $command, BulkWriteResult $result, array $failures, Throwable $previous): self
    {
        $count = count($failures);
        $error = new self(
            errorCode: NoSqlCode::BulkWriteFailed,
            message: "{$command} failed for {$count} of its operations; the counts of the result say what took effect.",
            previous: $previous,
        );
        $error->command = $command;
        $error->result = $result;
        $error->failures = $failures;

        return $error;
    }
}
