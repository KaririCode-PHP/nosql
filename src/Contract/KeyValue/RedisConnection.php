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
 *     $connection->execute('SET', ['app:greeting', 'hello', 'EX', '60']); // true
 *     $connection->execute('GET', ['app:greeting']);                       // 'hello'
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
