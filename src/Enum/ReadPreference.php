<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Enum;

// ── Enum: ReadPreference ─────────────────────────────────────────────
// Which members of a MongoDB replica set may answer a read.
// ─────────────────────────────────────────────────────────────────────

/**
 * The read preference modes of MongoDB. The default, Primary, reads what
 * the last acknowledged write left; the others may read from a secondary
 * that lags behind, which is a choice to make per connection, not by
 * accident.
 *
 * ARFA 1.3 E-003: backed because each value is the mode string the
 * MongoDB driver takes.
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
 * use KaririCode\NoSql\Enum\ReadPreference;
 * use KaririCode\NoSql\ValueObject\DocumentConnectionParams;
 *
 * $reports = new DocumentConnectionParams(database: 'shop', readPreference: ReadPreference::SecondaryPreferred);
 *
 * assert($reports->readPreference->value === 'secondaryPreferred');
 * ```
 *
 * References: ADR-018; MongoDB server selection specification, "Read preference".
 *
 * @api
 */
enum ReadPreference: string
{
    case Primary = 'primary';
    case PrimaryPreferred = 'primaryPreferred';
    case Secondary = 'secondary';
    case SecondaryPreferred = 'secondaryPreferred';
    case Nearest = 'nearest';
}
