<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\DeadlineExceededException;

// ── Exception: SearchTimedOutException ───────────────────────────────
// A search past its time limit (code 6303).
// ─────────────────────────────────────────────────────────────────────

/**
 * A search or request that ran past its time limit on the cluster; its
 * results would be partial.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract DeadlineExceeded failure, code NS_6303
 * (NoSqlCode::SearchTimedOut). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * OperationTimedOutException, so a catch of that name takes it with the
 * other failures of its block.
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
 * use KaririCode\NoSql\Exception\NoSqlCode;
 * use KaririCode\NoSql\Exception\SearchTimedOutException;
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
 *     $search->search('orders', ['timeout' => '1ms']);
 * } catch (SearchTimedOutException $e) {
 *     $refused = $e->errorCode;
 * }
 * assert(isset($refused));
 * assert($refused === NoSqlCode::SearchTimedOut);
 * ```
 *
 * References: ADR-020; KaririCode Specification 4.8.1 §8.4; ADR-006,
 * ADR-022.
 *
 * @api
 */
final class SearchTimedOutException extends DeadlineExceededException implements OperationTimedOutException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: NoSqlCode::SearchTimedOut, message: $message);
    }

    public static function forRequest(string $command): self
    {
        $failure = new self($command . ' ran past its time limit on the server; its results would be partial.');
        $failure->command = $command;

        return $failure;
    }
}
