<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\InvalidCommandArgumentException;

// ── ValueObject: PendingRange ────────────────────────────────────────
// Which pending entries XPENDING lists: ids, how many, whose.
// ─────────────────────────────────────────────────────────────────────

/**
 * The range of XPENDING's extended form: entry ids from `$start` to
 * `$end` (`-` and `+` for the ends of the stream), up to `$count`
 * entries, of one consumer or of the whole group.
 *
 * Preconditions: a count of 1 or more.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $stale = $redis->xPending('orders', 'billing', new PendingRange(count: 100, consumer: 'worker-1'));
 *
 * References: ADR-008; Redis command XPENDING.
 *
 * @api
 */
final readonly class PendingRange
{
    /**
     * @throws ArgumentException for a count below 1
     */
    public function __construct(
        public string $start = '-',
        public string $end = '+',
        public int $count = 10,
        public ?string $consumer = null,
    ) {
        if ($count < 1) {
            throw InvalidCommandArgumentException::countBelowOne('XPENDING');
        }
    }
}
