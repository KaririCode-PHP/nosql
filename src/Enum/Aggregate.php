<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Enum;

// ── Enum: Aggregate ──────────────────────────────────────────────────
// How ZUNIONSTORE and ZINTERSTORE combine the scores of a member.
// ─────────────────────────────────────────────────────────────────────

/**
 * Sum, minimum or maximum of a member's weighted scores across the
 * source sets, for `zUnionStore()` and `zInterStore()`; Redis sums when
 * none is given.
 *
 * ARFA 1.3 E-003: backed because the values are the keywords AGGREGATE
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
 *     $redis->zUnionStore('ranking:all', ['ranking:a', 'ranking:b'], aggregate: Aggregate::Max);
 *
 * References: ADR-002; Redis commands ZUNIONSTORE, ZINTERSTORE.
 *
 * @api
 */
enum Aggregate: string
{
    case Sum = 'SUM';
    case Min = 'MIN';
    case Max = 'MAX';
}
