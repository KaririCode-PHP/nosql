<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

// ── ValueObject: SearchBulkResult ────────────────────────────────────
// What a search bulk request did, counted by result.
// ─────────────────────────────────────────────────────────────────────

/**
 * The outcome of `bulk()`: how many actions created, updated or deleted
 * a document, found nothing to delete or update, or changed nothing, and
 * how many failed; `$ids` gives the id of each action in the order sent,
 * generated ids included. A SearchBulkFailedException carries one of
 * these when some actions failed.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $result = $search->bulk($actions);
 *     $result->created; // 2
 *
 * References: ADR-020; Elasticsearch, "Bulk API".
 *
 * @api
 */
final readonly class SearchBulkResult
{
    /**
     * @param list<string> $ids
     */
    public function __construct(
        public int $created = 0,
        public int $updated = 0,
        public int $deleted = 0,
        public int $notFound = 0,
        public int $noop = 0,
        public int $failed = 0,
        public array $ids = [],
        public int $tookMs = 0,
    ) {}
}
