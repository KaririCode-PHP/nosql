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
 *         return new SearchResponse(200, '{"_index":"orders","_id":"1042","found":true,"_source":{"status":"paid'
 *             . '"},"_version":3,"_seq_no":7,"_primary_term":1}');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 *
 * $order = $search->get('orders', '1042');
 *
 * assert($order !== null && $order->source['status'] === 'paid' && $order->seqNo === 7);
 * ```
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
