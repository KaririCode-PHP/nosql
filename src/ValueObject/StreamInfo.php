<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

// ── ValueObject: StreamInfo ──────────────────────────────────────────
// What XINFO STREAM tells about a stream.
// ─────────────────────────────────────────────────────────────────────

/**
 * The length of a stream, how many consumer groups read it, the last id
 * generated and the ids of its first and last entries (null when the
 * stream is empty). These fields are the ones every Redis version from
 * 5.0 reports; the client ignores the others, so a server that adds
 * fields does not break it.
 *
 * Preconditions: built by RedisKeyValueClient from the reply.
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
 *         return [
 *             'length', 2, 'groups', 1, 'last-generated-id', '1700000000001-0',
 *             'first-entry', ['1700000000000-0', ['id', '42']], 'last-entry', ['1700000000001-0', ['id', '43']],
 *         ];
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * $info = $redis->xInfo('orders');
 *
 * assert($info->length === 2 && $info->firstEntryId === '1700000000000-0');
 * ```
 *
 * References: ADR-008; Redis command XINFO STREAM.
 *
 * @api
 */
final readonly class StreamInfo
{
    public function __construct(
        public int $length,
        public int $groups,
        public string $lastGeneratedId,
        public ?string $firstEntryId,
        public ?string $lastEntryId,
    ) {}
}
