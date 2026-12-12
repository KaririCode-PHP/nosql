<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\NotFoundException;

// ── Exception: ConnectionNotFoundException ───────────────────────────
// The registry holds no connection under the name asked for (6372).
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised by ConnectionRegistry when a name was never registered, so a
 * misspelled connection name fails at the call that used it.
 *
 * Preconditions: built only through the named constructor.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $connections->keyValue('cahce');
 *     // [NS_6372] No connection is registered as "cahce".
 *
 * References: ADR-003; ADR-006.
 *
 * @api
 */
final class ConnectionNotFoundException extends NotFoundException implements NoSqlException
{
    public static function forName(string $name): self
    {
        return new self(NoSqlCode::ConnectionNotRegistered, 'No connection is registered as ' . self::quote($name) . '.');
    }
}
