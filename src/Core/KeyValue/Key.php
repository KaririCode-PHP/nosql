<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\KeyValue;

// ── KeyValue: Key ────────────────────────────────────────────────────
// Marks a command argument as a key, so the client prefixes it.
// ─────────────────────────────────────────────────────────────────────

/**
 * Wraps an argument of a Command that names a key. The client puts its
 * prefix in front of every Key and of nothing else, which is how a
 * generic command and a transaction stay inside the client's keyspace:
 * the position of keys differs from command to command, so the caller
 * marks them.
 *
 * Preconditions: none; Redis keys may be any string, the empty one
 * included.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Core\KeyValue\Command;
 * use KaririCode\NoSql\Core\KeyValue\Key;
 *
 * $key = new Key('greeting');
 * $command = new Command('GET', [$key]);
 * assert($command->arguments === [$key] && $key->name === 'greeting');
 * ```
 *
 * References: ADR-015; ADR-016.
 *
 * @api
 */
final readonly class Key
{
    public function __construct(public string $name) {}
}
