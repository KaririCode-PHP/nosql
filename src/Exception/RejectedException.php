<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ResourceExhaustedException;

// ── Exception: RejectedException ─────────────────────────────────────
// The search cluster refused a request it had no capacity for (6304).
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised when Elasticsearch or OpenSearch answers 429: a thread pool
 * queue is full (`es_rejected_execution_exception`) or a circuit breaker
 * tripped (`circuit_breaking_exception`). Nothing ran, so the request can
 * be sent again later; `$retryAfterSeconds` holds the server's
 * Retry-After when it sent one. The family is ResourceExhausted.
 *
 * Preconditions: built only through the named constructor.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $search->bulk($actions);
 *     } catch (RejectedException $e) {
 *         sleep($e->retryAfterSeconds ?? 1); // then send the same actions again
 *     }
 *
 * References: ADR-006; ADR-020; Elasticsearch, "Thread pools" and "Circuit breaker errors".
 *
 * @api
 */
final class RejectedException extends ResourceExhaustedException implements NoSqlException
{
    public private(set) string $command = '';

    public private(set) string $errorType = '';

    public static function forRequest(string $command, string $errorType, ?int $retryAfterSeconds): self
    {
        $error = new self(
            errorCode: NoSqlCode::SearchRejected,
            message: "{$command} was refused: the search cluster has no capacity for it now; nothing ran.",
            retryAfterSeconds: $retryAfterSeconds,
        );
        $error->command = $command;
        $error->errorType = preg_match('/\A[a-z][a-z0-9_]{0,99}\z/', $errorType) === 1 ? $errorType : '';

        return $error;
    }
}
