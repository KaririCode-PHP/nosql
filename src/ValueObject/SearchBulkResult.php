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
 * ```php
 * use KaririCode\NoSql\Contract\Search\SearchConnection;
 * use KaririCode\NoSql\Core\Search\RestSearchClient;
 * use KaririCode\NoSql\ValueObject\SearchBulkAction;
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
 *         return new SearchResponse(200, '{"took":4,"errors":false,"items":[{"index":{"_id":"a1","status":201,"r'
 *             . 'esult":"created"}}]}');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 *
 * $result = $search->bulk([SearchBulkAction::index('orders', ['total' => 99.9])]);
 *
 * assert($result->created === 1 && $result->ids === ['a1']);   // the id the cluster generated
 * ```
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
