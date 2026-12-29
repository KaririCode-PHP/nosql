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
 * [$hit] = $search->search('orders')->hits;
 *
 * assert($hit->index === 'orders-v2' && $hit->source['total'] === 99.9);   // the index behind the alias
 * ```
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
