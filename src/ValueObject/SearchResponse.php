<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

// ── ValueObject: SearchResponse ──────────────────────────────────────
// The status and the body Elasticsearch or OpenSearch answered with.
// ─────────────────────────────────────────────────────────────────────

/**
 * What a SearchConnection returns for a request that reached a host,
 * whatever its status: the client reads the status and the body and
 * decides what the answer means. `$retryAfterSeconds` holds the
 * Retry-After header of a 429, when the server sent one.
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
 * use KaririCode\NoSql\ValueObject\SearchResponse;
 *
 * $response = new SearchResponse(429, '', retryAfterSeconds: 30);   // what a connection hands the client
 *
 * assert($response->status === 429 && $response->retryAfterSeconds === 30);
 * ```
 *
 * References: ADR-020.
 *
 * @api
 */
final readonly class SearchResponse
{
    public function __construct(
        public int $status,
        public string $body = '',
        public ?int $retryAfterSeconds = null,
    ) {}
}
