<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;
use KaririCode\NoSql\ValueObject\SearchBulkResult;

// ── Exception: SearchBulkFailedException ─────────────────────────────
// Actions of a search bulk request failed; the others took effect (6302).
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised when a `_bulk` request answers with `errors: true`: some actions
 * failed and the others took effect, since a bulk request is not a
 * transaction. `$result` counts what took effect, and `$failures` gives
 * the error type of each failed action by its position in the list sent.
 * A delete of a missing document is not a failure: it counts as
 * not found.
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
 *     } catch (SearchBulkFailedException $e) {
 *         $e->failures; // [1 => 'version_conflict_engine_exception']
 *     }
 *
 * References: ADR-006; ADR-020; Elasticsearch, "Bulk API".
 *
 * @api
 */
final class SearchBulkFailedException extends RuntimeException implements NoSqlException
{
    public private(set) ?SearchBulkResult $result = null;

    /** @var array<int, string> the error type of each failed action, by its position */
    public private(set) array $failures = [];

    /**
     * @param array<int, string> $failures
     */
    public static function forFailures(SearchBulkResult $result, array $failures): self
    {
        $count = count($failures);
        $error = new self(
            NoSqlCode::SearchBulkFailed,
            "bulk failed for {$count} of its actions; the counts of the result say what took effect.",
        );
        $error->result = $result;
        $error->failures = $failures;

        return $error;
    }
}
