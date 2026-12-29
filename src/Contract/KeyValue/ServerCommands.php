<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Contract\KeyValue;

// ── Contract: ServerCommands ─────────────────────────────────────────
// Commands about the server and the whole database.
// ─────────────────────────────────────────────────────────────────────

/**
 * Checks the server, reads its INFO and clock, and counts or empties
 * the selected database. DBSIZE and FLUSHDB reach every key of the
 * database, so a client with a key prefix refuses them (ADR-015): a
 * tenant's client must not count or erase other tenants' keys.
 *
 * Preconditions: `info()` takes a section name of letters, digits and
 * underscores; `dbSize()` and `flushDb()` need a client without a
 * prefix.
 *
 * Thread-safety: as the connection: one command at a time.
 *
 * Side effects: network I/O; `flushDb()` deletes every key of the
 * database.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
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
 *             'INFO' => "# Server\r\nredis_version:7.4.1\r\n",
 *             'TIME' => ['1800000000', '250000'],
 *             default => true,
 *         };
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * assert($redis->info('server')['redis_version'] === '7.4.1');
 * assert($redis->time()[0] === 1_800_000_000);
 * ```
 *
 * References: ADR-015; Redis commands PING, INFO, DBSIZE, FLUSHDB, TIME.
 *
 * @api
 */
interface ServerCommands
{
    /** True when the server answers PING; false on any failure, without throwing. */
    public function ping(): bool;

    /** @return array<string, string> field => value of the section, or of the default sections */
    public function info(?string $section = null): array;

    public function dbSize(): int;

    public function flushDb(bool $async = false): void;

    /** @return array{int, int} seconds and microseconds of the server's clock */
    public function time(): array;
}
