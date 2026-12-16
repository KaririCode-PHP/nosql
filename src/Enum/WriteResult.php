<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Enum;

// ── Enum: WriteResult ────────────────────────────────────────────────
// What a search write did to its document.
// ─────────────────────────────────────────────────────────────────────

/**
 * The `result` Elasticsearch and OpenSearch report for a write: the
 * document was created, updated or deleted, the update changed nothing
 * (`noop`), or the document to update or delete was not there.
 *
 * ARFA 1.3 E-003: backed because the values are read from the replies.
 *
 * Preconditions: none; the cases are constants.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $search->update('orders', '1042', ['status' => 'paid']) === WriteResult::Updated;
 *
 * References: ADR-020; Elasticsearch, "Update API".
 *
 * @api
 */
enum WriteResult: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case NotFound = 'not_found';
    case Noop = 'noop';
}
