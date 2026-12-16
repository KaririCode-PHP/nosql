<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ConflictException;

// ── Exception: VersionConflictException ──────────────────────────────
// A search write met a document that exists or that changed (6301).
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised when Elasticsearch or OpenSearch answers 409 with
 * `version_conflict_engine_exception`: `create()` met a document that
 * already has the id, a write asked for a sequence number and primary
 * term that no longer match, or a delete by query met documents that
 * changed while it ran. The family is Conflict: the request is sound, the
 * data disagrees, so the caller reads again and decides. The server's
 * reason, which quotes the id, stays in `$reply`.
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
 *         $search->create('orders', '1042', $order);
 *     } catch (VersionConflictException $e) {
 *         // [NS_6301] create failed: the document already exists or changed since it was read.
 *     }
 *
 * References: ADR-006; ADR-020; Elasticsearch, "Optimistic concurrency control".
 *
 * @api
 */
final class VersionConflictException extends ConflictException implements NoSqlException
{
    public private(set) string $command = '';

    public private(set) string $reply = '';

    public static function forRequest(string $command, string $reply): self
    {
        $error = new self(
            errorCode: NoSqlCode::VersionConflict,
            message: "{$command} failed: the document already exists or changed since it was read.",
        );
        $error->command = $command;
        $error->reply = $reply;

        return $error;
    }
}
