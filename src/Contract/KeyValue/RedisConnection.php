<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Contract\KeyValue;

use KaririCode\NoSql\Contract\NoSqlConnection;
use KaririCode\NoSql\Exception\CommandFailedException;

// ── Contract: RedisConnection ────────────────────────────────────────
// Sends one command of the Redis protocol and returns its reply.
// ─────────────────────────────────────────────────────────────────────

/**
 * The only thing a Redis driver does for the key-value client: send a
 * command, exactly as given, and hand back the reply in one shape on
 * every driver. A status reply (`+OK`, `+QUEUED`, `+PONG`) is `true`, a
 * nil reply is `null`, an integer is an `int`, a bulk string a `string`,
 * an array a list of those; an error reply, at any depth, throws
 * CommandFailedException. The connection never prefixes keys or encodes
 * values: RedisKeyValueClient does both, so phpredis and Predis behave
 * the same (ADR-012).
 *
 * Preconditions: `$command` is a command name; `$arguments` are the
 * arguments in protocol order, already prefixed and encoded.
 *
 * Thread-safety: one command at a time per connection.
 *
 * Side effects: network I/O; opens the connection on first use.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
 * use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
 *
 * // an in-memory connection, enough for a client that only sets and gets
 * $memory = new class implements RedisConnection {
 *     public function connect(): void {}
 *     public function disconnect(): void {}
 *     public function isConnected(): bool { return true; }
 *     public function ping(): bool { return true; }
 *
 *     private array $keys = [];
 *
 *     public function execute(string $command, array $arguments): array|string|int|bool|null
 *     {
 *         if ($command === 'SET') {
 *             $this->keys[$arguments[0]] = $arguments[1];
 *
 *             return true;
 *         }
 *
 *         return $this->keys[$arguments[0]] ?? null;
 *     }
 * };
 * $redis = new RedisKeyValueClient($memory, prefix: 'app:');
 * $redis->set('greeting', 'hello');
 *
 * assert($memory->execute('GET', ['app:greeting']) === 'hello');
 * ```
 *
 * References: ADR-003; ADR-012; Redis protocol specification (RESP2).
 *
 * @api
 */
interface RedisConnection extends NoSqlConnection
{
    /**
     * @param list<string> $arguments
     *
     * @return true|int|string|list<mixed>|null each element of a list again one of these
     *
     * @throws \KaririCode\NoSql\Exception\CommandFailedException for an error reply, at any depth
     * @throws \KaririCode\NoSql\Exception\UnexpectedReplyException for a reply that is not a Redis reply
     * @throws \KaririCode\NoSql\Exception\ConnectionException when the store cannot be reached or the connection breaks
     * @throws \KaririCode\NoSql\Exception\ConfigurationException when the driver is not installed
     */
    public function execute(string $command, array $arguments): bool|int|string|array|null;
}
