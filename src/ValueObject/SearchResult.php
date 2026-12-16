<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

// ── ValueObject: SearchResult ────────────────────────────────────────
// The hits, the total and the aggregations of one search.
// ─────────────────────────────────────────────────────────────────────

/**
 * What `search()` returns: the total of matching documents, exact when
 * `$totalIsExact` (by default the servers count exactly up to 10 000,
 * then report a lower bound; `track_total_hits: true` in the body counts
 * them all), the highest score, the hits of the page, the aggregations
 * as the server returned them, and the time the cluster took.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $result = $search->search('orders', ['query' => ['term' => ['status' => 'paid']], 'size' => 20]);
 *     $result->total; // 42
 *
 * References: ADR-020; Elasticsearch, "Search API", "Track total hits".
 *
 * @api
 */
final readonly class SearchResult
{
    /**
     * @param list<SearchHit>         $hits
     * @param array<array-key, mixed> $aggregations
     */
    public function __construct(
        public int $total,
        public bool $totalIsExact,
        public ?float $maxScore,
        public array $hits,
        public array $aggregations = [],
        public int $tookMs = 0,
    ) {}
}
