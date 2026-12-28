<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;
use KaririCode\NoSql\Enum\ReplyShape;
use Throwable;

// ── Exception: UnexpectedSearchReplyException ────────────────────────
// A search answer of the wrong shape (code 6307).
// ─────────────────────────────────────────────────────────────────────

/**
 * An answer of the search cluster that is not JSON of the shape of its
 * API, or one past the size limit of the transport.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Runtime failure, code NS_6307
 * (NoSqlCode::UnexpectedSearchReply). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
 * UnexpectedReplyException, so a catch of that name takes it with the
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
 * use KaririCode\NoSql\Exception\UnexpectedSearchReplyException;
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
 *         return new SearchResponse(200, '<html>Bad gateway</html>');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 * // a proxy answered in place of the cluster
 * try {
 *     $search->get('orders', '7');
 * } catch (UnexpectedSearchReplyException $e) {
 *     $refused = $e->errorCode;
 * }
 * assert(isset($refused));
 * assert($refused === NoSqlCode::UnexpectedSearchReply);
 * ```
 *
 * References: ADR-020; ADR-021; KaririCode Specification 4.8.1 §8.4;
 * ADR-006, ADR-022.
 *
 * @api
 */
final class UnexpectedSearchReplyException extends RuntimeException implements UnexpectedReplyException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    /** The shape the reply should have had. */
    public private(set) ?ReplyShape $expected = null;

    /** The field of the answer that lacks the shape; empty when the whole answer does. */
    public private(set) string $field = '';

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: NoSqlCode::UnexpectedSearchReply, message: $message, previous: $previous);
    }

    public static function forRequest(string $command, ReplyShape $expected, mixed $reply, ?Throwable $previous = null): self
    {
        $failure = new self("The reply to {$command} is not {$expected->label()}" . ': it is ' . self::describe($reply) . '.', $previous);
        $failure->command = $command;
        $failure->expected = $expected;

        return $failure;
    }

    public static function atField(string $command, string $field, ReplyShape $expected, mixed $reply): self
    {
        $failure = new self("The reply to {$command} is not {$expected->label()}" . ' at ' . $field . ': it is ' . self::describe($reply) . '.');
        $failure->command = $command;
        $failure->expected = $expected;
        $failure->field = $field;

        return $failure;
    }

    private static function describe(mixed $reply): string
    {
        return match (true) {
            is_string($reply) => 'a string of ' . strlen($reply) . ' bytes',
            is_array($reply) => 'an array of ' . count($reply) . ' elements',
            default => get_debug_type($reply),
        };
    }
}
