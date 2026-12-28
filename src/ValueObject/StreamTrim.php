<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\InvalidCommandArgumentException;

// ── ValueObject: StreamTrim ──────────────────────────────────────────
// How long a stream may grow: MAXLEN, exact or about.
// ─────────────────────────────────────────────────────────────────────

/**
 * The MAXLEN of XADD and XTRIM: keep at most `$maxLen` entries, removing
 * the oldest. With `$approximate` (`~`) Redis trims only whole nodes of
 * its radix tree, which is much cheaper and may keep a few entries more.
 *
 * Preconditions: a length of 0 or more.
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
 * use KaririCode\NoSql\ValueObject\StreamTrim;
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
 *         return $arguments === ['events', 'MAXLEN', '~', '10000', '*', 'type', 'paid'] ? '1-0' : null;
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * $id = $redis->xAdd('events', ['type' => 'paid'], trim: new StreamTrim(10_000, approximate: true));
 *
 * assert($id === '1-0');
 * ```
 *
 * References: ADR-008; Redis commands XADD, XTRIM.
 *
 * @api
 */
final readonly class StreamTrim
{
    /**
     * @throws ArgumentException for a negative length
     */
    public function __construct(
        public int $maxLen,
        public bool $approximate = false,
    ) {
        if ($maxLen < 0) {
            throw InvalidCommandArgumentException::negativeMaxLength();
        }
    }
}
