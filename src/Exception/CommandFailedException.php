<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

// ── Exception: CommandFailedException ────────────────────────────────
// A command the server refused (codes 6220, 6260, 6300).
// ─────────────────────────────────────────────────────────────────────

/**
 * A command the server refused: a MongoDB error, an error reply of the
 * key-value store, a search request the cluster answered with an error.
 * Each class keeps the server text in `$reply`, out of the message.
 *
 * Implemented by the final failures DocumentCommandFailedException
 * (NS_6220), KeyValueCommandFailedException (NS_6260),
 * SearchRequestFailedException (NS_6300). Since 6.0.0 it is an interface:
 * each failure is its own final class (ADR-022), and a catch of this name
 * keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try { $client->incr('name'); } catch (CommandFailedException $e) { $log->error($e->getMessage()); }
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
interface CommandFailedException extends NoSqlException
{
    /** The command, as the package names it. */
    public string $command { get; }

    /** The server's text, which can repeat keys, ids and arguments; never part of the message. */
    public string $reply { get; }
}
