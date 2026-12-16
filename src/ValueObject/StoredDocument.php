<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

// ── ValueObject: StoredDocument ──────────────────────────────────────
// A document read by id, with what a conditional write needs.
// ─────────────────────────────────────────────────────────────────────

/**
 * What `get()` and `mget()` return for a document that exists: its index
 * and id, its source as a PHP array, and its version, sequence number
 * and primary term. The last two make a later write conditional on the
 * document not having changed (WriteOptions).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $doc = $search->get('orders', '1042');
 *     $doc?->source['status'];
 *
 * References: ADR-020; Elasticsearch, "Get API", "Optimistic concurrency control".
 *
 * @api
 */
final readonly class StoredDocument
{
    /**
     * @param array<array-key, mixed> $source
     */
    public function __construct(
        public string $index,
        public string $id,
        public array $source,
        public int $version,
        public int $seqNo,
        public int $primaryTerm,
    ) {}
}
