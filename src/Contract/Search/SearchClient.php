<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Contract\Search;

use KaririCode\NoSql\Enum\Refresh;
use KaririCode\NoSql\Enum\WriteResult;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\Exception\SearchBulkFailedException;
use KaririCode\NoSql\Exception\SearchRequestFailedException;
use KaririCode\NoSql\Exception\VersionConflictException;
use KaririCode\NoSql\ValueObject\AliasAction;
use KaririCode\NoSql\ValueObject\SearchBulkAction;
use KaririCode\NoSql\ValueObject\SearchBulkResult;
use KaririCode\NoSql\ValueObject\SearchHit;
use KaririCode\NoSql\ValueObject\SearchResult;
use KaririCode\NoSql\ValueObject\StoredDocument;
use KaririCode\NoSql\ValueObject\WriteOptions;

// ── Contract: SearchClient ───────────────────────────────────────────
// The document, search and index APIs Elasticsearch and OpenSearch share.
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes, reads, searches, bulk requests and index administration under
 * the names of the REST APIs (ADR-002), the same on Elasticsearch and
 * OpenSearch. Documents, query bodies, settings and mappings go in as
 * PHP arrays, JSON objects as string-keyed arrays (`(object) []` for an
 * empty one, as in `match_all`), and come back the same way. Every
 * failure is a coded NoSqlException: an index or alias that does not
 * exist (6305), a version conflict (6301), failed actions of a bulk
 * request (6302), a search past its time limit (6303), a cluster with no
 * capacity (6304), an argument refused before sending (6306), any other
 * error answer, and a page of a scan or a count that not every shard
 * answered (6300, with the HTTP status and the error type).
 *
 * Preconditions: index, alias and template names as the servers accept
 * them (lowercase, no wildcard), without `%`; patterns with `*` only where
 * a method reads (`search`, `scan`, `count`, `refresh`); ids of 1 to 512
 * bytes.
 *
 * Thread-safety: one operation at a time per connection.
 *
 * Side effects: network I/O; writes change the cluster.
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
 *         return new SearchResponse(200, '{"took":2,"timed_out":false,"hits":{"total":{"value":1,"relation":"eq"'
 *             . '},"max_score":1.0,"hits":[{"_index":"orders","_id":"1042","_score":1.0'
 *             . ',"_source":{"status":"paid"}}]}}');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 *
 * $result = $search->search('orders', ['query' => ['term' => ['status' => 'paid']]]);
 *
 * assert($result->total === 1 && $result->hits[0]->id === '1042');
 * ```
 *
 * References: ADR-002; ADR-020; ADR-021; Elasticsearch REST APIs; OpenSearch REST APIs.
 *
 * @api
 */
interface SearchClient
{
    // ── Documents ────────────────────────────────────────────────────────

    /**
     * Writes the document whole, under `$id` or a new id.
     *
     * @param array<string, mixed> $document
     *
     * @return string the id of the document
     */
    public function index(string $index, array $document, ?string $id = null, ?WriteOptions $options = null): string;

    /**
     * Writes a new document; VersionConflictException (6301) when the id exists.
     *
     * @param array<string, mixed> $document
     */
    public function create(string $index, string $id, array $document, ?WriteOptions $options = null): void;

    /** The document, or null when the index holds none with that id. */
    public function get(string $index, string $id): ?StoredDocument;

    /** Whether the document exists; false too when the index does not. */
    public function exists(string $index, string $id): bool;

    /**
     * @param list<string> $ids
     *
     * @return array<string, StoredDocument|null> by id, in the order asked; null for a missing document
     */
    public function mget(string $index, array $ids): array;

    /**
     * Merges the changes into the document; with `docAsUpsert`, creates it from them when missing.
     *
     * @param array<string, mixed> $changes
     *
     * @return WriteResult Updated, Noop, Created (by the upsert) or NotFound
     */
    public function update(string $index, string $id, array $changes, ?WriteOptions $options = null): WriteResult;

    /** @return bool true when a document was deleted, false when none had the id */
    public function delete(string $index, string $id, ?WriteOptions $options = null): bool;

    /**
     * Sends the actions in one `_bulk` request; SearchBulkFailedException (6302) when some failed.
     *
     * @param list<SearchBulkAction> $actions
     */
    public function bulk(array $actions, Refresh $refresh = Refresh::No): SearchBulkResult;

    // ── Searches ─────────────────────────────────────────────────────────

    /**
     * Runs one search; shard failures fail it instead of returning part of the hits.
     *
     * @param string|list<string>  $target indexes, aliases or patterns
     * @param array<string, mixed> $body   the query DSL: query, aggs, sort, size, from, search_after, …
     */
    public function search(string|array $target, array $body = []): SearchResult;

    /**
     * Every hit of the search, page by page through a scroll that is cleared at the end;
     * SearchRequestFailedException (6300) from the loop at a page that not every shard answered.
     *
     * @param string|list<string>  $target indexes, aliases or patterns
     * @param array<string, mixed> $body   the query DSL, without size or from
     *
     * @return iterable<int, SearchHit>
     */
    public function scan(string|array $target, array $body = [], int $pageSize = 1000): iterable;

    /**
     * Counts the documents of every shard; SearchRequestFailedException (6300) when one did not answer.
     *
     * @param string|list<string>  $target indexes, aliases or patterns
     * @param array<string, mixed> $query  a query clause, `['term' => ['status' => 'paid']]`; empty counts all
     */
    public function count(string|array $target, array $query = []): int;

    /**
     * Deletes the documents the query matches; stops at the first version conflict (6301).
     *
     * @param array<string, mixed> $query a query clause
     *
     * @return int the documents deleted
     */
    public function deleteByQuery(string $index, array $query, bool $refresh = false): int;

    // ── Indexes ──────────────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $mappings
     */
    public function createIndex(string $index, array $settings = [], array $mappings = []): void;

    public function deleteIndex(string $index): void;

    public function indexExists(string $index): bool;

    /** @param string|list<string> $target indexes, aliases or patterns */
    public function refresh(string|array $target): void;

    /** @param array<string, mixed> $mappings */
    public function putMapping(string $index, array $mappings): void;

    /** @return array<array-key, mixed> the mappings of the index */
    public function mapping(string $index): array;

    /**
     * Applies every action at once, so an alias never points nowhere between them.
     *
     * @param list<AliasAction> $actions
     */
    public function updateAliases(array $actions): void;

    /** @return list<string> the indexes behind the alias, empty when it does not exist */
    public function resolveAlias(string $alias): array;

    /** @param array<string, mixed> $template index_patterns, template, priority, … */
    public function putIndexTemplate(string $name, array $template): void;

    public function deleteIndexTemplate(string $name): void;

    // ── Any other API ────────────────────────────────────────────────────

    /**
     * Sends one request to any API the methods above lack, with the same failures.
     *
     * @param array<string, string>     $query
     * @param array<string, mixed>|null $body
     *
     * @return array<array-key, mixed> the decoded answer, empty for an answer with no body
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null): array;
}
