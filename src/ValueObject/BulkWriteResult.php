<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

// ── ValueObject: BulkWriteResult ─────────────────────────────────────
// What the operations of a bulk write inserted, changed, deleted or upserted.
// ─────────────────────────────────────────────────────────────────────

/**
 * The counts of a bulk write, summed over its operations, and the ids:
 * `$insertedIds` and `$upsertedIds` map the position of an operation in
 * the list given to the `_id` it inserted. BulkWriteFailedException
 * carries one of these for the operations that took effect.
 *
 * Preconditions: counts as the server reported them.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\ValueObject\BulkWriteResult;
 *
 * $result = new BulkWriteResult(insertedCount: 2, matchedCount: 1, modifiedCount: 1, deletedCount: 1, upsertedCount: 0);
 *
 * assert($result->insertedCount + $result->modifiedCount + $result->deletedCount === 4);   // documents changed
 * ```
 *
 * References: ADR-017; MongoDB CRUD specification, "BulkWriteResult".
 *
 * @api
 */
final readonly class BulkWriteResult
{
    /**
     * @param array<array-key, mixed> $insertedIds position of the operation => `_id`
     * @param array<array-key, mixed> $upsertedIds position of the operation => `_id`
     */
    public function __construct(
        public int $insertedCount,
        public int $matchedCount,
        public int $modifiedCount,
        public int $deletedCount,
        public int $upsertedCount,
        public array $insertedIds = [],
        public array $upsertedIds = [],
    ) {}
}
