<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Enum;

// ── Enum: WriteResult ────────────────────────────────────────────────
// What a search write did to its document.
// ─────────────────────────────────────────────────────────────────────

/**
 * The `result` Elasticsearch and OpenSearch report for a write: the
 * document was created, updated or deleted, the update changed nothing
 * (`noop`), or the document to update or delete was not there.
 *
 * ARFA 1.3 E-003: backed because the values are read from the replies.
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
 * use KaririCode\NoSql\Enum\WriteResult;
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
 *         return new SearchResponse(200, '{"_id":"1042","result":"noop"}');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 *
 * $outcome = $search->update('orders', '1042', ['status' => 'paid']);
 *
 * assert($outcome === WriteResult::Noop);   // it was paid already
 * ```
 *
 * References: ADR-020; Elasticsearch, "Update API".
 *
 * @api
 */
enum WriteResult: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case NotFound = 'not_found';
    case Noop = 'noop';
}
