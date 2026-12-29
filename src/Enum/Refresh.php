<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Enum;

// ── Enum: Refresh ────────────────────────────────────────────────────
// When a search write becomes visible to searches.
// ─────────────────────────────────────────────────────────────────────

/**
 * The `refresh` parameter of Elasticsearch and OpenSearch writes: `No`
 * leaves the write to the next periodic refresh (one second by default),
 * `WaitFor` answers once a refresh has made it visible, and `Now` forces
 * a refresh of the shards it touched, which costs the cluster more.
 *
 * ARFA 1.3 E-003: backed because the values are sent as they are.
 *
 * Preconditions: none; the cases are constants.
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
 * use KaririCode\NoSql\Enum\Refresh;
 * use KaririCode\NoSql\ValueObject\SearchRequest;
 * use KaririCode\NoSql\ValueObject\SearchResponse;
 * use KaririCode\NoSql\ValueObject\WriteOptions;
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
 *         return new SearchResponse(200, '{"_id":"1042","result":"created"}');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 *
 * $id = $search->index('orders', ['status' => 'open'], '1042', new WriteOptions(refresh: Refresh::WaitFor));
 *
 * assert($id === '1042' && Refresh::WaitFor->value === 'wait_for');
 * ```
 *
 * References: ADR-020; Elasticsearch, "?refresh".
 *
 * @api
 */
enum Refresh: string
{
    case No = 'false';
    case WaitFor = 'wait_for';
    case Now = 'true';
}
