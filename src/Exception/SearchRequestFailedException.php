<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;

// ── Exception: SearchRequestFailedException ──────────────────────────
// A search request the cluster refused, or answered in part (code 6300).
// ─────────────────────────────────────────────────────────────────────

/**
 * A search request the cluster refused, or answered without every shard:
 * the HTTP status or the missing shards, and the error's type, go in the
 * message; the reason, which can quote the query, stays in `$reply`.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Runtime failure, code NS_6300
 * (NoSqlCode::SearchRequestFailed). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
 * CommandFailedException, so a catch of that name takes it with the other
 * failures of its block.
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
 * use KaririCode\NoSql\Exception\SearchRequestFailedException;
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
 *         return new SearchResponse(400, '{"error":{"type":"parsing_exception","reason":"unknown query [nope]"}}');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 *
 * try {
 *     $search->search('orders', ['query' => ['nope' => []]]);
 * } catch (SearchRequestFailedException $e) {
 *     $refused = $e->errorType;
 * }
 * assert(isset($refused));
 * assert($refused === 'parsing_exception');
 * ```
 *
 * References: ADR-006; ADR-020; KaririCode Specification 4.8.1 §8.4;
 * ADR-006, ADR-022.
 *
 * @api
 */
final class SearchRequestFailedException extends RuntimeException implements CommandFailedException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    /** The server's text, which can repeat keys, ids and arguments; never part of the message. */
    public private(set) string $reply = '';

    /** The HTTP status of the answer. */
    public private(set) int $serverCode = 0;

    /** The type of the search error (`parsing_exception`), when it has the form of one. */
    public private(set) string $errorType = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: NoSqlCode::SearchRequestFailed, message: $message);
    }

    public static function serverError(string $command, int $status, string $errorType, string $reply): self
    {
        $type = self::type($errorType);
        $failure = new self("{$command} failed: the server answered {$status}" . ($type === '' ? '' : " ({$type})") . '.');
        $failure->command = $command;
        $failure->reply = $reply;
        $failure->serverCode = $status;
        $failure->errorType = $type;

        return $failure;
    }

    /**
     * An answer with a status of success that lacks the part of a shard:
     * the type and the reply are those of the first shard that failed,
     * empty when the answer names none.
     */
    public static function partialAnswer(string $command, int $status, string $errorType, string $reply): self
    {
        $type = self::type($errorType);
        $failure = new self("{$command} failed: not every shard answered" . ($type === '' ? '' : " ({$type})") . ', so its results would be partial.');
        $failure->command = $command;
        $failure->reply = $reply;
        $failure->serverCode = $status;
        $failure->errorType = $type;

        return $failure;
    }

    private static function type(string $errorType): string
    {
        return preg_match('/\A[a-z][a-z0-9_]{0,99}\z/', $errorType) === 1 ? $errorType : '';
    }
}
