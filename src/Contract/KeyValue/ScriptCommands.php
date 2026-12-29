<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Contract\KeyValue;

// ── Contract: ScriptCommands ─────────────────────────────────────────
// Lua scripts run on the server, by source or by SHA1.
// ─────────────────────────────────────────────────────────────────────

/**
 * Runs Lua scripts on the server, atomically. Keys are passed apart from
 * the other arguments, so the client prefixes them: the script must name
 * keys only through KEYS. A script's source is code: build it from
 * constants, never from input, or load it once and run it by SHA1
 * (CWE-94). Replies keep the connection's shape (true, null, int, string
 * or a list of these); a Lua `false` is nil, a Lua number is an integer,
 * as in Redis.
 *
 * Preconditions: scripts come from the application, not from requests.
 *
 * Thread-safety: as the connection; the server runs one script at a time.
 *
 * Side effects: network I/O; whatever the script does to the store.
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
 *         return $command === 'SCRIPT' ? str_repeat('a', 40) : 5;
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * $sha = $redis->scriptLoad('return redis.call("INCRBY", KEYS[1], ARGV[1])');
 *
 * assert($redis->evalSha($sha, ['visits'], [5]) === 5);
 * ```
 *
 * References: ADR-002; ADR-015; Redis commands EVAL, EVALSHA, SCRIPT
 * LOAD, SCRIPT EXISTS; CWE-94; OWASP ASVS 5.0 V1.3.2.
 *
 * @api
 */
interface ScriptCommands
{
    /**
     * @param list<string>           $keys
     * @param list<float|int|string> $arguments
     *
     * @return true|int|string|list<mixed>|null each element of a list again one of these
     */
    public function eval(string $script, array $keys = [], array $arguments = []): bool|int|string|array|null;

    /**
     * @param list<string>           $keys
     * @param list<float|int|string> $arguments
     *
     * @return true|int|string|list<mixed>|null each element of a list again one of these
     */
    public function evalSha(string $sha1, array $keys = [], array $arguments = []): bool|int|string|array|null;

    /** @return string the script's SHA1, for evalSha() */
    public function scriptLoad(string $script): string;

    /** @return list<bool> one per SHA1 */
    public function scriptExists(string ...$sha1s): array;
}
