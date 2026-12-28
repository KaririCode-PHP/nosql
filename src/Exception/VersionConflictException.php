<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ConflictException;

// ── Exception: VersionConflictException ──────────────────────────────
// A document that changed since it was read (code 6301).
// ─────────────────────────────────────────────────────────────────────

/**
 * A search write whose document already exists, or changed since it was
 * read (409).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Conflict failure, code NS_6301
 * (NoSqlCode::VersionConflict). Its private constructor fixes the code;
 * each named constructor states one rule.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\Search\SearchConnection;
 * use KaririCode\NoSql\Core\Search\RestSearchClient;
 * use KaririCode\NoSql\Exception\VersionConflictException;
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
 *         return new SearchResponse(409, '{"error":{"type":"version_conflict_engine_exception"}}');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 *
 * try {
 *     $search->create('orders', '7', ['total' => 99.9]);
 * } catch (VersionConflictException $e) {
 *     $refused = $e->command;
 * }
 * assert(isset($refused));
 * assert($refused === 'create');
 * ```
 *
 * References: ADR-020; optimistic concurrency control; KaririCode
 * Specification 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
final class VersionConflictException extends ConflictException implements NoSqlException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    /** The server's text, which can repeat keys, ids and arguments; never part of the message. */
    public private(set) string $reply = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: NoSqlCode::VersionConflict, message: $message);
    }

    public static function forRequest(string $command, string $reply): self
    {
        $failure = new self($command . ' failed: the document already exists or changed since it was read.');
        $failure->command = $command;
        $failure->reply = $reply;

        return $failure;
    }
}
