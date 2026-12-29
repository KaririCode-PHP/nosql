<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

// ── ValueObject: UpdateResult ────────────────────────────────────────
// What an updateOne, updateMany or replaceOne matched, changed or inserted.
// ─────────────────────────────────────────────────────────────────────

/**
 * `$matchedCount` documents matched the filter and `$modifiedCount` of
 * them changed (a document already as the update would leave it is
 * matched but not modified); with an upsert that matched nothing,
 * `$upsertedId` is the `_id` of the inserted document, otherwise null.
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
 * use KaririCode\NoSql\ValueObject\UpdateResult;
 *
 * $result = new UpdateResult(matchedCount: 1, modifiedCount: 0);   // the user was active already
 *
 * assert($result->matchedCount === 1 && $result->modifiedCount === 0 && $result->upsertedId === null);
 * ```
 *
 * References: ADR-017; MongoDB CRUD specification, "UpdateResult".
 *
 * @api
 */
final readonly class UpdateResult
{
    public function __construct(
        public int $matchedCount,
        public int $modifiedCount,
        public mixed $upsertedId = null,
    ) {}
}
