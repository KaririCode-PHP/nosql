<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ResourceExhaustedException;

// ── Exception: RejectedException ─────────────────────────────────────
// A request the cluster had no capacity for (code 6304).
// ─────────────────────────────────────────────────────────────────────

/**
 * A search request the cluster refused for lack of capacity (429): nothing
 * ran; `$retryAfterSeconds` says when to try again when the cluster said.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract ResourceExhausted failure, code NS_6304
 * (NoSqlCode::SearchRejected). Its private constructor fixes the code;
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
 * use KaririCode\NoSql\Exception\RejectedException;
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
 *         return new SearchResponse(429, '{"error":{"type":"es_rejected_execution_exception"}}');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 *
 * try {
 *     $search->get('orders', '1042');
 * } catch (RejectedException $e) {
 *     $refused = $e->errorType;
 * }
 * assert(isset($refused));
 * assert($refused === 'es_rejected_execution_exception');
 * ```
 *
 * References: ADR-020; RFC 9110 §10.2.3; KaririCode Specification 4.8.1
 * §8.4; ADR-006, ADR-022.
 *
 * @api
 */
final class RejectedException extends ResourceExhaustedException implements NoSqlException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    /** The type of the search error (`es_rejected_execution_exception`), when it has the form of one. */
    public private(set) string $errorType = '';

    private function __construct(string $message, ?int $retryAfterSeconds)
    {
        parent::__construct(errorCode: NoSqlCode::SearchRejected, message: $message, retryAfterSeconds: $retryAfterSeconds);
    }

    public static function forRequest(string $command, string $errorType, ?int $retryAfterSeconds): self
    {
        $failure = new self("{$command} was refused: the search cluster has no capacity for it now; nothing ran.", $retryAfterSeconds);
        $failure->command = $command;
        $failure->errorType = preg_match('/\A[a-z][a-z0-9_]{0,99}\z/', $errorType) === 1 ? $errorType : '';

        return $failure;
    }
}
