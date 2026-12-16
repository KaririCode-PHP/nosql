<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Enum;

// ── Enum: ReturnDocument ─────────────────────────────────────────────
// Which version of a document findOneAndUpdate and findOneAndReplace return.
// ─────────────────────────────────────────────────────────────────────

/**
 * Before returns the document as it was when the server found it, which
 * is MongoDB's default; After returns it as the update or the
 * replacement left it.
 *
 * Preconditions: none; the cases are constants.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $mongo->findOneAndUpdate('counters', ['_id' => 'orders'], ['$inc' => ['next' => 1]],
 *         new FindAndModifyOptions(returnDocument: ReturnDocument::After, upsert: true));
 *
 * References: ADR-017; MongoDB CRUD specification, "Find And Modify".
 *
 * @api
 */
enum ReturnDocument
{
    case Before;
    case After;
}
