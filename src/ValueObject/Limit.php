<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\InvalidCommandArgumentException;

// ── ValueObject: Limit ───────────────────────────────────────────────
// The page of a range by score: where it starts and how long it is.
// ─────────────────────────────────────────────────────────────────────

/**
 * The LIMIT of ZRANGEBYSCORE and ZREVRANGEBYSCORE: skip `$offset`
 * members, then return up to `$count`; a negative count returns all of
 * them from the offset on, as in Redis. Redis takes the two together, so
 * they are one value.
 *
 * Preconditions: an offset of 0 or more.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $page = $redis->zRangeByScore('ranking', '1000', '+inf', new Limit(offset: 20, count: 10));
 *
 * References: ADR-002; Redis commands ZRANGEBYSCORE, ZREVRANGEBYSCORE.
 *
 * @api
 */
final readonly class Limit
{
    /**
     * @throws ArgumentException for a negative offset
     */
    public function __construct(
        public int $offset,
        public int $count,
    ) {
        if ($offset < 0) {
            throw InvalidCommandArgumentException::negativeOffset('LIMIT');
        }
    }
}
