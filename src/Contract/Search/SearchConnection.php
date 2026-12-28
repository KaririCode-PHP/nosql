<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Contract\Search;

use KaririCode\NoSql\Contract\NoSqlConnection;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use KaririCode\NoSql\ValueObject\SearchRequest;
use KaririCode\NoSql\ValueObject\SearchResponse;

// ── Contract: SearchConnection ───────────────────────────────────────
// Carries one HTTP request to an Elasticsearch or OpenSearch cluster.
// ─────────────────────────────────────────────────────────────────────

/**
 * A search cluster as the client sees it: a request goes to a host and
 * its status and body come back, whatever the status, since deciding
 * what an answer means is the client's work (ADR-020). A request that
 * reads goes to the next host when one does not answer; one that writes
 * goes to one host only, because a write whose answer was lost may have
 * run.
 *
 * Preconditions: none; connections open on first use.
 *
 * Thread-safety: one request at a time.
 *
 * Side effects: network I/O.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\Search\SearchConnection;
 * use KaririCode\NoSql\ValueObject\SearchRequest;
 * use KaririCode\NoSql\ValueObject\SearchResponse;
 *
 * // stands in for the cluster; a connection hands back any status
 * $cluster = new class implements SearchConnection {
 *     public function connect(): void {}
 *     public function disconnect(): void {}
 *     public function isConnected(): bool { return true; }
 *     public function ping(): bool { return true; }
 *
 *     public function send(SearchRequest $request): SearchResponse
 *     {
 *         return new SearchResponse($request->path === '/_cluster/health' ? 200 : 404, '{}');
 *     }
 * };
 *
 * assert($cluster->send(new SearchRequest('GET', '/_cluster/health'))->status === 200);
 * ```
 *
 * References: ADR-020; ADR-021.
 *
 * @api
 */
interface SearchConnection extends NoSqlConnection
{
    /**
     * @throws ConnectionException      when no host answered a read (6200, nothing ran) or the network failed while a write was on its way (6201, it may have run)
     * @throws ArgumentException        when the HTTP transport refused to send the request (6306)
     * @throws UnexpectedReplyException when the answer has no HTTP status, no body of text, or is past the transport's size limit (6307)
     */
    public function send(SearchRequest $request): SearchResponse;
}
