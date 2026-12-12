<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Enum;

// ── Enum: ListPosition ───────────────────────────────────────────────
// Where LINSERT puts the new element, relative to the pivot.
// ─────────────────────────────────────────────────────────────────────

/**
 * Before or after the pivot element, for `lInsert()`. The 4.0.0 tarball
 * took a string and, on phpredis, inserted after the pivot for anything
 * other than `'BEFORE'`, so `'before'` went the wrong way.
 *
 * ARFA 1.3 E-003: backed because the values are the keywords LINSERT
 * takes in the Redis protocol, sent as they are.
 *
 * Preconditions: none; the cases are constants.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $redis->lInsert('steps', ListPosition::Before, 'deploy', 'test');
 *
 * References: ADR-002; Redis command LINSERT.
 *
 * @api
 */
enum ListPosition: string
{
    case Before = 'BEFORE';
    case After = 'AFTER';
}
