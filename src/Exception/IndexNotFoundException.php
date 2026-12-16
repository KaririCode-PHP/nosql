<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\NotFoundException;

// ── Exception: IndexNotFoundException ────────────────────────────────
// A search request named an index or alias that does not exist (6305).
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised when Elasticsearch or OpenSearch answers 404 with
 * `index_not_found_exception`: the request named an index or an alias
 * the cluster does not have. A missing document is not this: `get()`
 * answers null, `delete()` false and `update()` WriteResult::NotFound.
 * The message names no index, since index names can carry tenant or
 * user data; the server's reason, which does, stays in `$reply`.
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
 *         $search->search('orders-2026', ['query' => ['match_all' => (object) []]]);
 *     } catch (IndexNotFoundException $e) {
 *         // [NS_6305] search failed: the index or alias does not exist.
 *     }
 *
 * References: ADR-006; ADR-020.
 *
 * @api
 */
final class IndexNotFoundException extends NotFoundException implements NoSqlException
{
    public private(set) string $command = '';

    public private(set) string $reply = '';

    public static function forRequest(string $command, string $reply): self
    {
        $error = new self(
            errorCode: NoSqlCode::IndexNotFound,
            message: "{$command} failed: the index or alias does not exist.",
        );
        $error->command = $command;
        $error->reply = $reply;

        return $error;
    }
}
