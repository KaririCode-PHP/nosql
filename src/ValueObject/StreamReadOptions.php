<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\InvalidCommandArgumentException;

// ── ValueObject: StreamReadOptions ───────────────────────────────────
// How much a group read takes, how long it waits, and whether to ack.
// ─────────────────────────────────────────────────────────────────────

/**
 * The options of XREADGROUP: read up to `$count` entries per stream,
 * wait up to `$blockMs` milliseconds for new ones (0 waits for ever),
 * and with `$noAck` skip the pending list, so entries count as handled
 * when read: at most once instead of at least once.
 *
 * Preconditions: a count of 1 or more; a wait of 0 or more.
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
 * use KaririCode\NoSql\ValueObject\StreamReadOptions;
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
 *         return in_array('NOACK', $arguments, true) ? null : [['orders', []]];
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * $worker = new Consumer(group: 'billing', name: 'worker-1');
 * $options = new StreamReadOptions(count: 10, blockMs: 40, noAck: true);
 *
 * assert($redis->xReadGroup($worker, ['orders' => '>'], $options) === []);   // nothing arrived
 * ```
 *
 * References: ADR-008; Redis command XREADGROUP.
 *
 * @api
 */
final readonly class StreamReadOptions
{
    /**
     * @throws ArgumentException for a count below 1 or a negative wait
     */
    public function __construct(
        public ?int $count = null,
        public ?int $blockMs = null,
        public bool $noAck = false,
    ) {
        if ($count !== null && $count < 1) {
            throw InvalidCommandArgumentException::countBelowOne('XREADGROUP');
        }

        if ($blockMs !== null && $blockMs < 0) {
            throw InvalidCommandArgumentException::negativeBlock('XREADGROUP');
        }
    }
}
