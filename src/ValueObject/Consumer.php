<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

// ── ValueObject: Consumer ────────────────────────────────────────────
// One consumer of a stream consumer group: the group and its own name.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names who reads through a consumer group: the group and the consumer
 * inside it, which XREADGROUP and XCLAIM always take together. Redis
 * creates a consumer the first time it reads.
 *
 * Preconditions: none; Redis takes any group and consumer name.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
 * use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
 * use KaririCode\NoSql\ValueObject\Consumer;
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
 *         return [['orders', [['1700000000000-0', ['id', '42']]]]];
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * $worker = new Consumer(group: 'billing', name: 'worker-1');
 * $entries = $redis->xReadGroup($worker, ['orders' => '>']);
 *
 * assert($entries['orders']['1700000000000-0'] === ['id' => '42']);
 * ```
 *
 * References: ADR-008; Redis commands XREADGROUP, XCLAIM.
 *
 * @api
 */
final readonly class Consumer
{
    public function __construct(
        public string $group,
        public string $name,
    ) {}
}
