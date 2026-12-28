<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;
use KaririCode\NoSql\ValueObject\SearchBulkResult;

// ── Exception: SearchBulkFailedException ─────────────────────────────
// Actions of a bulk request that failed (code 6302).
// ─────────────────────────────────────────────────────────────────────

/**
 * Actions of a search bulk request that failed; `$result` counts what took
 * effect and `$failures` holds the error type of each failed action by its
 * position.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Runtime failure, code NS_6302
 * (NoSqlCode::SearchBulkFailed). Its private constructor fixes the code;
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
 * use KaririCode\NoSql\Exception\SearchBulkFailedException;
 * use KaririCode\NoSql\ValueObject\SearchBulkAction;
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
 *         return new SearchResponse(200, '{"took":3,"errors":true,"items":[{"create":{"_id":"1042","status":409,'
 *             . '"error":{"type":"version_conflict_engine_exception"}}}]}');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 *
 * try {
 *     $search->bulk([SearchBulkAction::create('orders', '1042', ['total' => 99.9])]);
 * } catch (SearchBulkFailedException $e) {
 *     $refused = $e->failures;
 * }
 * assert(isset($refused));
 * assert($refused === [0 => 'version_conflict_engine_exception']);
 * ```
 *
 * References: ADR-020; the bulk API; KaririCode Specification 4.8.1 §8.4;
 * ADR-006, ADR-022.
 *
 * @api
 */
final class SearchBulkFailedException extends RuntimeException implements NoSqlException
{
    /** What took effect. */
    public private(set) ?SearchBulkResult $result = null;

    /** @var array<int, string> the error type of each failed action, by its position */
    public private(set) array $failures = [];

    private function __construct(string $message)
    {
        parent::__construct(errorCode: NoSqlCode::SearchBulkFailed, message: $message);
    }

    /** @param array<int, string> $failures the error type of each failed action, by its position */
    public static function forFailures(SearchBulkResult $result, array $failures): self
    {
        $count = count($failures);
        $failure = new self("bulk failed for {$count} of its actions; the counts of the result say what took effect.");
        $failure->result = $result;
        $failure->failures = $failures;

        return $failure;
    }
}
