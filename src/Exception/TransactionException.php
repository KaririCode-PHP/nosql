<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

// ── Exception: TransactionException ──────────────────────────────────
// A transaction that did not complete as asked (codes 6225, 6262, 6263).
// ─────────────────────────────────────────────────────────────────────

/**
 * A transaction that did not complete as asked: a Redis command that
 * failed inside EXEC, a watched key that changed, a MongoDB commit the
 * server did not confirm.
 *
 * Implemented by the final failures TransactionAbortedException (NS_6263),
 * TransactionCommitUnknownException (NS_6225), TransactionFailedException
 * (NS_6262). Since 6.0.0 it is an interface: each failure is its own final
 * class (ADR-022), and a catch of this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
 * use KaririCode\NoSql\Core\KeyValue\Command;
 * use KaririCode\NoSql\Core\KeyValue\Key;
 * use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
 * use KaririCode\NoSql\Exception\NoSqlCode;
 * use KaririCode\NoSql\Exception\TransactionException;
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
 *         return $command === 'EXEC' ? null : true;
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * try {
 *     $redis->transaction(new Command('INCR', [new Key('stock')]));
 * } catch (TransactionException $e) {
 *     $refused = $e->errorCode;
 * }
 * assert(isset($refused));
 * assert($refused === NoSqlCode::TransactionAborted);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
interface TransactionException extends NoSqlException {}
