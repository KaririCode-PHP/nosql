<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Enum\ReturnDocument;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\InvalidDocumentArgumentException;

// ── ValueObject: FindAndModifyOptions ────────────────────────────────
// The options of findOneAndUpdate, findOneAndReplace and findOneAndDelete.
// ─────────────────────────────────────────────────────────────────────

/**
 * Which version of the document comes back (`$returnDocument`, MongoDB's
 * default Before), whether a missing document is inserted (`$upsert`),
 * which fields come back (`$projection`), which document the sort picks
 * when several match (`$sort`), and the time limit on the server.
 * findOneAndDelete refuses After and an upsert, which mean nothing for a
 * deletion.
 *
 * Preconditions: `$maxTimeMs` at least 1 when set.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $next = $mongo->findOneAndUpdate('counters', ['_id' => 'orders'], ['$inc' => ['value' => 1]],
 *         new FindAndModifyOptions(returnDocument: ReturnDocument::After, upsert: true));
 *
 * References: ADR-017; MongoDB CRUD specification, "Find And Modify".
 *
 * @api
 */
final readonly class FindAndModifyOptions
{
    /**
     * @param array<string, mixed> $projection
     * @param array<string, int>   $sort
     *
     * @throws ArgumentException for a time limit below 1
     */
    public function __construct(
        public ReturnDocument $returnDocument = ReturnDocument::Before,
        public bool $upsert = false,
        public array $projection = [],
        public array $sort = [],
        public ?int $maxTimeMs = null,
    ) {
        if ($maxTimeMs !== null && $maxTimeMs < 1) {
            throw InvalidDocumentArgumentException::timeLimitBelowOneMillisecond('findOneAndModify');
        }
    }
}
