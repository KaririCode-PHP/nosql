<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;

// ── Exception: SearchRequestFailedException ──────────────────────────
// A search request the cluster refused (code 6300).
// ─────────────────────────────────────────────────────────────────────

/**
 * A search request the cluster refused: the HTTP status and the error's
 * type go in the message; the reason, which can quote the query, stays in
 * `$reply`.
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
 *     $search->search('orders', ['query' => ['nope' => []]]);   // SearchRequestFailedException NS_6300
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
        $type = preg_match('/\A[a-z][a-z0-9_]{0,99}\z/', $errorType) === 1 ? $errorType : '';
        $failure = new self("{$command} failed: the server answered {$status}" . ($type === '' ? '' : " ({$type})") . '.');
        $failure->command = $command;
        $failure->reply = $reply;
        $failure->serverCode = $status;
        $failure->errorType = $type;

        return $failure;
    }
}
