<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;

// ── Exception: TransactionAbortedException ───────────────────────────
// A transaction a watched key stopped (code 6263).
// ─────────────────────────────────────────────────────────────────────

/**
 * A Redis transaction that did not run because a watched key changed
 * before EXEC.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Runtime failure, code NS_6263
 * (NoSqlCode::TransactionAborted). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * TransactionException, so a catch of that name takes it with the other
 * failures of its block.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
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
 * use KaririCode\NoSql\Exception\TransactionAbortedException;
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
 * // EXEC answers nil when a watched key changed
 * try {
 *     $redis->transaction(new Command('INCR', [new Key('stock')]));
 * } catch (TransactionAbortedException $e) {
 *     $refused = $e->errorCode;
 * }
 * assert(isset($refused));
 * assert($refused === NoSqlCode::TransactionAborted);
 * ```
 *
 * References: ADR-016; Redis WATCH; KaririCode Specification 4.8.1 §8.4;
 * ADR-006, ADR-022.
 *
 * @api
 */
final class TransactionAbortedException extends RuntimeException implements TransactionException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: NoSqlCode::TransactionAborted, message: $message);
    }

    public static function watchedKeyChanged(): self
    {
        return new self('The transaction did not run: a watched key changed before EXEC.');
    }
}
