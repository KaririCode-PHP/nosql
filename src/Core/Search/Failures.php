<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Search;

use KaririCode\NoSql\Exception\ConnectionFailedException;
use KaririCode\NoSql\Exception\IndexNotFoundException;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\Exception\RejectedException;
use KaririCode\NoSql\Exception\SearchRequestFailedException;
use KaririCode\NoSql\Exception\SearchTimedOutException;
use KaririCode\NoSql\Exception\VersionConflictException;
use KaririCode\NoSql\ValueObject\SearchResponse;

// ── Search: Failures ─────────────────────────────────────────────────
// Turns an error answer of the cluster into a coded NoSqlException.
// ─────────────────────────────────────────────────────────────────────

/**
 * The one place where an HTTP status and the error object of an answer
 * become the package's exceptions: 401 is a refused connection (6200), a
 * missing index or alias 6305, 409 a version conflict (6301), 429 a
 * rejection with its Retry-After (6304), 408 and 504 a time limit (6303),
 * anything else 6300 with the status and the error's type. The reason,
 * which can quote ids and queries, stays in the exception's `$reply`.
 *
 * Preconditions: `$response` has a status of 400 or more, or one the
 * operation does not accept.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw Failures::of('get', $response, Json::error($response->body)); // IndexNotFoundException for 404 index_not_found_exception
 *
 * References: ADR-006; ADR-020; Elasticsearch, "Common options", errors.
 *
 * @internal
 */
final class Failures
{
    /**
     * @param array<array-key, mixed> $body the decoded answer
     */
    public static function of(string $command, SearchResponse $response, array $body): NoSqlException
    {
        $type = self::type($body);
        $reason = self::reason($body);

        return match (true) {
            $response->status === 401 => ConnectionFailedException::credentialsRefused($command),
            $type === 'index_not_found_exception' => IndexNotFoundException::forRequest($command, $reason),
            $response->status === 409 => VersionConflictException::forRequest($command, $reason),
            $response->status === 429 => RejectedException::forRequest(command: $command, errorType: $type, retryAfterSeconds: $response->retryAfterSeconds),
            $response->status === 408, $response->status === 504 => SearchTimedOutException::forRequest($command),
            default => SearchRequestFailedException::serverError(command: $command, status: $response->status, errorType: $type, reply: $reason),
        };
    }

    /**
     * The type of the error object (`parsing_exception`); empty when the answer has none, or an error that is text.
     *
     * @param array<array-key, mixed> $body
     */
    public static function type(array $body): string
    {
        $error = isset($body['error']) && is_array($body['error']) ? $body['error'] : [];

        return isset($error['type']) && is_string($error['type']) ? $error['type'] : '';
    }

    /**
     * The reason of the error object, or the error itself when it is text; it can quote ids and queries.
     *
     * @param array<array-key, mixed> $body
     */
    public static function reason(array $body): string
    {
        $error = isset($body['error']) && is_array($body['error']) ? $body['error'] : [];

        return match (true) {
            isset($body['error']) && is_string($body['error']) => $body['error'],
            isset($error['reason']) && is_string($error['reason']) => $error['reason'],
            default => '',
        };
    }
}
