<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Contract\KeyValue;

use KaririCode\NoSql\ValueObject\Consumer;
use KaririCode\NoSql\ValueObject\PendingEntry;
use KaririCode\NoSql\ValueObject\PendingRange;
use KaririCode\NoSql\ValueObject\StreamInfo;
use KaririCode\NoSql\ValueObject\StreamReadOptions;
use KaririCode\NoSql\ValueObject\StreamTrim;

// ── Contract: StreamCommands ─────────────────────────────────────────
// Commands on streams: appends, reads, consumer groups, trimming.
// ─────────────────────────────────────────────────────────────────────

/**
 * Appends entries to streams and reads them, alone or through consumer
 * groups. Entries come back keyed by id (`1700000000000-0`), each a map
 * of field => value; reads from several streams are keyed by stream,
 * without the client's prefix. `xGroupCreate()` returns false when the
 * group exists (the `BUSYGROUP` reply) and throws on any other failure,
 * where the 4.0.0 tarball's helper swallowed every error, connection
 * failures included. An entry deleted while it was pending comes back
 * with no fields. The options that travel together are values: a
 * StreamTrim (MAXLEN), a Consumer (group and name), StreamReadOptions
 * and a PendingRange.
 *
 * Preconditions: `xAdd()` takes at least one field; reads take at least
 * one stream; counts are at least 1 and waits not negative; `xAck()`
 * and `xClaim()` take at least one id.
 *
 * Thread-safety: as the connection: one command at a time; a blocking
 * read holds the connection until it returns.
 *
 * Side effects: network I/O; appends, group changes, reads through a
 * group (which move entries to the pending list), acknowledgements,
 * claims and trims change the store.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
 * use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
 * use KaririCode\NoSql\ValueObject\Consumer;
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
 *         return match ($command) {
 *             'XADD' => '1700000000000-0',
 *             'XREADGROUP' => [['orders', [['1700000000000-0', ['id', '42']]]]],
 *             default => 1,
 *         };
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * $redis->xAdd('orders', ['id' => '42'], trim: new StreamTrim(100_000, approximate: true));
 * $worker = new Consumer(group: 'billing', name: 'worker-1');
 * foreach ($redis->xReadGroup($worker, ['orders' => '>']) as $stream => $entries) {
 *     assert($redis->xAck($stream, 'billing', ...array_keys($entries)) === 1);
 * }
 * assert($entries['1700000000000-0'] === ['id' => '42']);
 * ```
 *
 * References: ADR-002; ADR-008; Redis commands XADD, XLEN, XRANGE,
 * XREVRANGE, XREAD, XGROUP, XREADGROUP, XACK, XPENDING, XCLAIM, XTRIM,
 * XINFO STREAM.
 *
 * @api
 */
interface StreamCommands
{
    /**
     * @param array<array-key, string> $fields field => value
     *
     * @return string the id of the new entry
     */
    public function xAdd(string $key, array $fields, string $id = '*', ?StreamTrim $trim = null): string;

    public function xLen(string $key): int;

    /** @return array<string, array<array-key, string>> id => fields */
    public function xRange(string $key, string $start = '-', string $end = '+', ?int $count = null): array;

    /** @return array<string, array<array-key, string>> id => fields, newest first */
    public function xRevRange(string $key, string $end = '+', string $start = '-', ?int $count = null): array;

    /**
     * @param array<array-key, string> $streams stream => the id to read after
     *
     * @return array<array-key, array<string, array<array-key, string>>> stream => id => fields; empty when the wait ran out
     */
    public function xRead(array $streams, ?int $count = null, ?int $blockMs = null): array;

    /** @return bool false when the group already exists */
    public function xGroupCreate(string $key, string $group, string $id = '$', bool $mkStream = false): bool;

    public function xGroupDestroy(string $key, string $group): bool;

    /**
     * @param array<array-key, string> $streams stream => `>` for new entries, or an id to re-read the pending ones
     *
     * @return array<array-key, array<string, array<array-key, string>>> stream => id => fields; empty when the wait ran out
     */
    public function xReadGroup(Consumer $consumer, array $streams, ?StreamReadOptions $options = null): array;

    /** @return int the entries acknowledged */
    public function xAck(string $key, string $group, string ...$ids): int;

    /** @return list<PendingEntry> the first ten of the whole group when no range is given */
    public function xPending(string $key, string $group, ?PendingRange $range = null): array;

    /** @return array<string, array<array-key, string>> id => fields of the entries now owned by `$consumer` */
    public function xClaim(string $key, Consumer $consumer, int $minIdleMs, string ...$ids): array;

    /** @return int the entries removed */
    public function xTrim(string $key, StreamTrim $trim): int;

    public function xInfo(string $key): StreamInfo;
}
