<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Enum\Refresh;
use KaririCode\NoSql\Exception\ArgumentException;

// ── ValueObject: WriteOptions ────────────────────────────────────────
// Visibility and optimistic concurrency of one search write.
// ─────────────────────────────────────────────────────────────────────

/**
 * The options a write of one document takes together: `$refresh` says
 * when it becomes visible to searches; `$ifSeqNo` with `$ifPrimaryTerm`
 * makes the write conditional on the document not having changed since
 * it was read (a StoredDocument carries both); `$docAsUpsert` makes
 * `update()` create the document from the changes when it is missing.
 *
 * Preconditions: `$ifSeqNo` and `$ifPrimaryTerm` set together, the first
 * 0 or more, the second 1 or more.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $doc = $search->get('orders', '1042');
 *     $search->index('orders', $changed, '1042', new WriteOptions(ifSeqNo: $doc->seqNo, ifPrimaryTerm: $doc->primaryTerm));
 *
 * References: ADR-020; Elasticsearch, "Optimistic concurrency control".
 *
 * @api
 */
final readonly class WriteOptions
{
    /**
     * @throws ArgumentException for a sequence number without its primary term, or either out of range
     */
    public function __construct(
        public Refresh $refresh = Refresh::No,
        public ?int $ifSeqNo = null,
        public ?int $ifPrimaryTerm = null,
        public bool $docAsUpsert = false,
    ) {
        if (($ifSeqNo === null) !== ($ifPrimaryTerm === null)) {
            throw ArgumentException::invalidSearch('write', 'ifSeqNo and ifPrimaryTerm go together.');
        }

        if (($ifSeqNo !== null && $ifSeqNo < 0) || ($ifPrimaryTerm !== null && $ifPrimaryTerm < 1)) {
            throw ArgumentException::invalidSearch('write', 'ifSeqNo must be 0 or more and ifPrimaryTerm 1 or more.');
        }
    }
}
