<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

// ── Exception: CommandFailedException ────────────────────────────────
// A command the server refused (codes 6220, 6260, 6300).
// ─────────────────────────────────────────────────────────────────────

/**
 * A command the server refused: a MongoDB error, an error reply of the
 * key-value store, a search request the cluster answered with an error or
 * without every shard. Each class keeps the server text in `$reply`, out
 * of the message.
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
 * ```php
 * use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
 * use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
 * use KaririCode\NoSql\Exception\CommandFailedException;
 * use KaririCode\NoSql\Exception\KeyValueCommandFailedException;
 *
 * // stands in for a driver that got an error reply
 * $server = new class implements RedisConnection {
 *     public function connect(): void {}
 *     public function disconnect(): void {}
 *     public function isConnected(): bool { return true; }
 *     public function ping(): bool { return true; }
 *
 *     public function execute(string $command, array $arguments): array|string|int|bool|null
 *     {
 *         throw KeyValueCommandFailedException::errorReply($command, 'WRONGTYPE not a counter');
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 * try {
 *     $redis->incr('name');
 * } catch (CommandFailedException $e) {
 *     $refused = $e->reply;
 * }
 * assert(isset($refused));
 * assert($refused === 'WRONGTYPE not a counter');
 * ```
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
