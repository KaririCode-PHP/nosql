<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Exception\ArgumentException;

// ── ValueObject: SearchRequest ───────────────────────────────────────
// One HTTP request to Elasticsearch or OpenSearch, before it has a host.
// ─────────────────────────────────────────────────────────────────────

/**
 * What the search client hands to a SearchConnection: the method, the
 * path from the root of the cluster (`/orders/_doc/1042`, its segments
 * already encoded), the query parameters, and the body with its content
 * type (`application/json`, or `application/x-ndjson` for `_bulk`).
 * `$operation` names the client operation that sends it, for messages,
 * which never quote the path, since it can hold ids. `$safe` marks a
 * POST that only reads (a search, a count, mget), safe in the sense of
 * RFC 9110: like GET and HEAD, it may go to another host when one does
 * not answer. The connection adds the host and the credentials.
 *
 * Preconditions: one of GET, HEAD, POST, PUT and DELETE; a path that
 * starts with `/`, holds no `..` segment, no `?` and no `#`; only a POST
 * is marked safe.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new SearchRequest('PUT', '/orders/_doc/1042', ['refresh' => 'wait_for'], '{"total":99.9}', operation: 'index');
 *
 * References: ADR-020; ADR-021; RFC 9110, "Methods" and "Safe Methods".
 *
 * @api
 */
final readonly class SearchRequest
{
    public const string JSON = 'application/json';

    public const string NDJSON = 'application/x-ndjson';

    /**
     * @param array<string, string> $query
     *
     * @throws ArgumentException for a method, a path or a content type out of the rules
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $query = [],
        public ?string $body = null,
        public string $contentType = self::JSON,
        public string $operation = 'request',
        public bool $safe = false,
    ) {
        if (!in_array(needle: $method, haystack: ['GET', 'HEAD', 'POST', 'PUT', 'DELETE'], strict: true)) {
            throw ArgumentException::invalidSearch('request', 'the method must be GET, HEAD, POST, PUT or DELETE.');
        }

        if (preg_match('#\A(?!.*/\.\.?(?:/|\z))/[^?\#\x00-\x20\x7F]*\z#', $path) !== 1) {
            throw ArgumentException::invalidSearch('request', 'the path must start with "/" and hold no "..", "?", "#", space or control character.');
        }

        if ($contentType !== self::JSON && $contentType !== self::NDJSON) {
            throw ArgumentException::invalidSearch('request', 'the content type must be application/json or application/x-ndjson.');
        }

        if (preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,63}\z/', $operation) !== 1) {
            throw ArgumentException::invalidSearch('request', 'the operation must be a name of letters, digits and "_".');
        }

        if ($safe && $method !== 'POST') {
            throw ArgumentException::invalidSearch('request', 'only a POST is marked safe: GET and HEAD are safe already, PUT and DELETE change the cluster.');
        }
    }

    /** The request only reads, so another host may answer it when one fails: GET, HEAD or a POST marked safe. */
    public function reads(): bool
    {
        return $this->safe || $this->method === 'GET' || $this->method === 'HEAD';
    }
}
