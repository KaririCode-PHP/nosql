<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

// ── Exception: OperationTimedOutException ────────────────────────────
// An operation past its time limit (codes 6224, 6303).
// ─────────────────────────────────────────────────────────────────────

/**
 * A MongoDB operation or a search request that ran past its time limit on
 * the server.
 *
 * Implemented by the final failures DocumentTimedOutException (NS_6224),
 * SearchTimedOutException (NS_6303). Since 6.0.0 it is an interface: each
 * failure is its own final class (ADR-022), and a catch of this name keeps
 * working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\Search\SearchConnection;
 * use KaririCode\NoSql\Core\Search\RestSearchClient;
 * use KaririCode\NoSql\Exception\OperationTimedOutException;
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
 *         return new SearchResponse(200, '{"took":1,"timed_out":true,"hits":{"total":{"value":0,"relation":"eq"}'
 *             . ',"hits":[]}}');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 *
 * try {
 *     $search->search('orders');
 * } catch (OperationTimedOutException $e) {
 *     $refused = $e->command;
 * }
 * assert(isset($refused));
 * assert($refused === 'search');
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
interface OperationTimedOutException extends NoSqlException
{
    /** The command, as the package names it. */
    public string $command { get; }
}
