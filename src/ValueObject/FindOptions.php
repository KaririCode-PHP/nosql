<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\InvalidDocumentArgumentException;

// ── ValueObject: FindOptions ─────────────────────────────────────────
// Which fields, in which order, how many and for how long a find runs.
// ─────────────────────────────────────────────────────────────────────

/**
 * The options of find and findOne: `$projection` keeps or drops fields,
 * `$sort` orders by fields (1 ascending, -1 descending), `$limit` caps
 * the documents (0 for no cap), `$skip` passes over the first ones,
 * `$maxTimeMs` stops the query on the server, and `$hint` names the index
 * to use.
 *
 * Preconditions: `$limit` and `$skip` 0 or more; `$maxTimeMs` at least 1
 * when set; `$hint` an index name when set.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\ValueObject\FindOptions;
 *
 * $newest = new FindOptions(sort: ['createdAt' => -1], limit: 20, skip: 40);   // the third page
 *
 * assert($newest->limit === 20 && $newest->skip === 40);
 * ```
 *
 * References: ADR-017; MongoDB CRUD specification, "Find".
 *
 * @api
 */
final readonly class FindOptions
{
    /**
     * @param array<string, mixed> $projection
     * @param array<string, int>   $sort
     *
     * @throws ArgumentException for a negative limit or skip, a time limit below 1 or an empty hint
     */
    public function __construct(
        public array $projection = [],
        public array $sort = [],
        public int $limit = 0,
        public int $skip = 0,
        public ?int $maxTimeMs = null,
        public ?string $hint = null,
    ) {
        if ($limit < 0 || $skip < 0) {
            throw InvalidDocumentArgumentException::negativeLimitOrSkip();
        }

        if ($maxTimeMs !== null && $maxTimeMs < 1) {
            throw InvalidDocumentArgumentException::timeLimitBelowOneMillisecond('find');
        }

        if ($hint === '') {
            throw InvalidDocumentArgumentException::emptyHint();
        }
    }
}
