<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Contract\KeyValue;

use KaririCode\NoSql\Core\KeyValue\Command;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\TransactionException;

// ── Contract: KeyValueClient ─────────────────────────────────────────
// The whole key-value API: every command group, transactions, pub/sub.
// ─────────────────────────────────────────────────────────────────────

/**
 * The client applications use for Redis, Valkey and other stores that
 * speak the Redis protocol. It joins the command groups, so code can
 * depend on the narrow interface it needs (a queue on StreamCommands, a
 * counter on StringCommands), and adds what spans them: MULTI/EXEC
 * transactions over Command values, WATCH for optimistic locking,
 * PUBLISH, and execute() for a command the typed API lacks, still under
 * the client's key prefix. Every method throws CommandFailedException
 * for an error reply and ConnectionException when the store cannot be
 * reached.
 *
 * Preconditions: the connection is configured; see each group.
 *
 * Thread-safety: as the connection: one command at a time. WATCH holds
 * for the connection, so watch, read and transaction() run in sequence.
 *
 * Side effects: network I/O; writes change the store.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
 * use KaririCode\NoSql\Core\KeyValue\Command;
 * use KaririCode\NoSql\Core\KeyValue\Key;
 * use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
 *
 * // stands in for a Redis server: it answers as Redis would
 * $server = new class implements RedisConnection {
 *     public function connect(): void {}
 *     public function disconnect(): void {}
 *     public function isConnected(): bool { return true; }
 *     public function ping(): bool { return true; }
 *
 *     public function execute(string $command, array $arguments): array|string|int|bool|null
 *     {
 *         return match ($command) {
 *             'MULTI', 'WATCH' => true,
 *             'GET' => '5',
 *             'EXEC' => [true, 1],
 *             default => true,   // +QUEUED
 *         };
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * $redis->watch('stock');
 * $left = (int) $redis->get('stock');
 * $replies = $redis->transaction(
 *     new Command('SET', [new Key('stock'), (string) ($left - 1)]),
 *     new Command('RPUSH', [new Key('shipments'), 'order-42']),
 * );
 *
 * assert($replies === [true, 1]);
 * ```
 *
 * References: ADR-001; ADR-012; ADR-016; SPEC-001 §3.
 *
 * @api
 */
interface KeyValueClient extends KeyCommands, StringCommands, HashCommands, ListCommands, SetCommands, SortedSetCommands, StreamCommands, ScriptCommands, ServerCommands
{
    /** @return int the subscribers that received the message */
    public function publish(string $channel, string $message): int;

    public function watch(string ...$keys): void;

    public function unwatch(): void;

    /**
     * Runs the commands between MULTI and EXEC, atomically.
     *
     * @return list<mixed> one reply per command, in the connection's shape
     *
     * @throws \KaririCode\NoSql\Exception\TransactionException when a watched key changed (6263) or a queued command failed (6262)
     * @throws \KaririCode\NoSql\Exception\CommandFailedException when the server refused to queue a command; the transaction is discarded
     * @throws \KaririCode\NoSql\Exception\UnexpectedReplyException when a reply is not the status the protocol gives
     * @throws \KaririCode\NoSql\Exception\ConnectionException when the store cannot be reached or the connection breaks
     * @throws \KaririCode\NoSql\Exception\ArgumentException for no command
     */
    public function transaction(Command ...$commands): array;

    /**
     * Runs one command the typed API does not cover, with its Key
     * arguments under the client's prefix.
     *
     * @return true|int|string|list<mixed>|null each element of a list again one of these
     */
    public function execute(Command $command): bool|int|string|array|null;
}
