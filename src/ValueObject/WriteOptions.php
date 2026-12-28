<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Enum\Refresh;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\InvalidSearchArgumentException;

// ── ValueObject: WriteOptions ────────────────────────────────────────
// Visibility and optimistic concurrency of one search write.
// ─────────────────────────────────────────────────────────────────────

/**
 * The options a write of one document takes together: `$refresh` says
 * when it becomes visible to searches; `$ifSeqNo` with `$ifPrimaryTerm`
 * makes the write conditional on the document not having changed since
 * it was read (a StoredDocument carries both); `$docAsUpsert` makes
 * `update()` create the document from the changes when it is missing.
 *
 * Preconditions: `$ifSeqNo` and `$ifPrimaryTerm` set together, the first
 * 0 or more, the second 1 or more.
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
 *         return new SearchResponse(200, '{"_id":"1042","result":"updated"}');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 *
 * $options = new WriteOptions(refresh: Refresh::WaitFor, ifSeqNo: 7, ifPrimaryTerm: 1);
 * $id = $search->index('orders', ['status' => 'paid'], '1042', $options);   // only if unchanged since read
 *
 * assert($id === '1042');
 * ```
 *
 * References: ADR-020; Elasticsearch, "Optimistic concurrency control".
 *
 * @api
 */
final readonly class WriteOptions
{
    /**
     * @throws ArgumentException for a sequence number without its primary term, or either out of range
     */
    public function __construct(
        public Refresh $refresh = Refresh::No,
        public ?int $ifSeqNo = null,
        public ?int $ifPrimaryTerm = null,
        public bool $docAsUpsert = false,
    ) {
        if (($ifSeqNo === null) !== ($ifPrimaryTerm === null)) {
            throw InvalidSearchArgumentException::seqNoWithoutPrimaryTerm();
        }

        if (($ifSeqNo !== null && $ifSeqNo < 0) || ($ifPrimaryTerm !== null && $ifPrimaryTerm < 1)) {
            throw InvalidSearchArgumentException::invalidSeqNoOrPrimaryTerm();
        }
    }
}
