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
 * ```php
 * use KaririCode\NoSql\Contract\Search\SearchConnection;
 * use KaririCode\NoSql\Core\Search\RestSearchClient;
 * use KaririCode\NoSql\ValueObject\SearchRequest;
 * use KaririCode\NoSql\ValueObject\SearchResponse;
 *
 * // stands in for the cluster: it answers as Elasticsearch would
 * $cluster = new class implements SearchConnection {
 *     public function connect(): void {}
 *     public function disconnect(): void {}
 *     public function isConnected(): bool { return true; }
 *     public function ping(): bool { return true; }
 *
 *     public function send(SearchRequest $request): SearchResponse
 *     {
 *         return new SearchResponse(200, '{"took":2,"timed_out":false,"hits":{"total":{"value":42,"relation":"eq'
 *             . '"},"max_score":1.5,"hits":[{"_index":"orders-v2","_id":"1042","_score"'
 *             . ':1.5,"_source":{"total":99.9}}]}}');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 *
 * $result = $search->search('orders', ['query' => ['term' => ['status' => 'paid']], 'size' => 1]);
 *
 * assert($result->total === 42 && $result->totalIsExact && count($result->hits) === 1);
 * ```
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
