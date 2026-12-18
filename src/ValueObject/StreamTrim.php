<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\InvalidCommandArgumentException;

// ── ValueObject: StreamTrim ──────────────────────────────────────────
// How long a stream may grow: MAXLEN, exact or about.
// ─────────────────────────────────────────────────────────────────────

/**
 * The MAXLEN of XADD and XTRIM: keep at most `$maxLen` entries, removing
 * the oldest. With `$approximate` (`~`) Redis trims only whole nodes of
 * its radix tree, which is much cheaper and may keep a few entries more.
 *
 * Preconditions: a length of 0 or more.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $redis->xAdd('events', $fields, trim: new StreamTrim(10_000, approximate: true));
 *
 * References: ADR-008; Redis commands XADD, XTRIM.
 *
 * @api
 */
final readonly class StreamTrim
{
    /**
     * @throws ArgumentException for a negative length
     */
    public function __construct(
        public int $maxLen,
        public bool $approximate = false,
    ) {
        if ($maxLen < 0) {
            throw InvalidCommandArgumentException::negativeMaxLength();
        }
    }
}
