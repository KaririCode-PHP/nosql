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
 * ```php
 * use KaririCode\NoSql\Enum\ReturnDocument;
 * use KaririCode\NoSql\ValueObject\FindAndModifyOptions;
 *
 * $options = new FindAndModifyOptions(returnDocument: ReturnDocument::After, upsert: true);
 *
 * assert($options->returnDocument === ReturnDocument::After);   // the counter as incremented
 * ```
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
