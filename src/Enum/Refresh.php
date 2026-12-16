<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Enum;

// ── Enum: Refresh ────────────────────────────────────────────────────
// When a search write becomes visible to searches.
// ─────────────────────────────────────────────────────────────────────

/**
 * The `refresh` parameter of Elasticsearch and OpenSearch writes: `No`
 * leaves the write to the next periodic refresh (one second by default),
 * `WaitFor` answers once a refresh has made it visible, and `Now` forces
 * a refresh of the shards it touched, which costs the cluster more.
 *
 * ARFA 1.3 E-003: backed because the values are sent as they are.
 *
 * Preconditions: none; the cases are constants.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $search->index('orders', $order, '1042', new WriteOptions(refresh: Refresh::WaitFor));
 *
 * References: ADR-020; Elasticsearch, "?refresh".
 *
 * @api
 */
enum Refresh: string
{
    case No = 'false';
    case WaitFor = 'wait_for';
    case Now = 'true';
}
