<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

// ── ValueObject: SearchHit ───────────────────────────────────────────
// One document a search found, with its score and sort values.
// ─────────────────────────────────────────────────────────────────────

/**
 * A hit of a search or a scan: the index it came from (an alias resolves
 * to the real index), its id, its score (null when the search sorted by
 * fields), its source as a PHP array, the sort values that
 * `search_after` takes to read the next page, and the highlighted
 * fragments by field.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     foreach ($search->search('orders', $body)->hits as $hit) {
 *         $hit->source['total'];
 *     }
 *
 * References: ADR-020; Elasticsearch, "Search API", "Paginate search results".
 *
 * @api
 */
final readonly class SearchHit
{
    /**
     * @param array<array-key, mixed> $source
     * @param list<mixed>             $sort
     * @param array<array-key, mixed> $highlight
     */
    public function __construct(
        public string $index,
        public string $id,
        public ?float $score,
        public array $source,
        public array $sort = [],
        public array $highlight = [],
    ) {}
}
