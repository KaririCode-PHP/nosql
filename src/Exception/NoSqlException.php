<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ErrorCode;
use Throwable;

// ── Exception: NoSqlException ────────────────────────────────────────
// The marker every exception of the package carries.
// ─────────────────────────────────────────────────────────────────────

/**
 * Lets one catch block take every failure of the package, whatever its
 * kariricode/contract family: each concrete exception implements it and
 * carries a NoSqlCode.
 *
 * Preconditions: none.
 *
 * Thread-safety: implementations are exceptions, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
 * use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
 * use KaririCode\NoSql\Exception\KeyValueCommandFailedException;
 * use KaririCode\NoSql\Exception\NoSqlCode;
 * use KaririCode\NoSql\Exception\NoSqlException;
 *
 * // stands in for a driver that got an error reply
 * $server = new class implements RedisConnection {
 *     public function connect(): void {}
 *     public function disconnect(): void {}
 *     public function isConnected(): bool { return true; }
 *     public function ping(): bool { return true; }
 *
 *     public function execute(string $command, array $arguments): array|string|int|bool|null
 *     {
 *         throw KeyValueCommandFailedException::errorReply($command, 'WRONGTYPE not a counter');
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 * try {
 *     $redis->incr('visits');
 * } catch (NoSqlException $e) {
 *     $refused = $e->errorCode;
 * }
 * assert(isset($refused));
 * assert($refused === NoSqlCode::CommandFailed);
 * ```
 *
 * References: ADR-006; kariricode/contract ADR-005 (exception families).
 *
 * @api
 */
interface NoSqlException extends Throwable
{
    public ErrorCode $errorCode { get; }
}
