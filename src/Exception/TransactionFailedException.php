<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;
use Throwable;

// ── Exception: TransactionFailedException ────────────────────────────
// A command that failed inside EXEC (code 6262).
// ─────────────────────────────────────────────────────────────────────

/**
 * A command queued in a Redis transaction that failed when EXEC ran it;
 * EXEC ran the others, and Redis does not roll them back.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Runtime failure, code NS_6262
 * (NoSqlCode::TransactionFailed). Its private constructor fixes the code;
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
 * use KaririCode\NoSql\Exception\KeyValueCommandFailedException;
 * use KaririCode\NoSql\Exception\TransactionFailedException;
 *
 * // stands in for a server whose EXEC reports a queued command that failed
 * $server = new class implements RedisConnection {
 *     public function connect(): void {}
 *     public function disconnect(): void {}
 *     public function isConnected(): bool { return true; }
 *     public function ping(): bool { return true; }
 *
 *     public function execute(string $command, array $arguments): array|string|int|bool|null
 *     {
 *         return $command === 'EXEC'
 *             ? throw KeyValueCommandFailedException::errorReply('EXEC', 'WRONGTYPE not a counter')
 *             : true;
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 * try {
 *     $redis->transaction(new Command('INCR', [new Key('name')]));
 * } catch (TransactionFailedException $e) {
 *     $refused = $e->queued;
 * }
 * assert(isset($refused));
 * assert($refused === 1);
 * ```
 *
 * References: ADR-016; Redis transactions; KaririCode Specification 4.8.1
 * §8.4; ADR-006, ADR-022.
 *
 * @api
 */
final class TransactionFailedException extends RuntimeException implements TransactionException
{
    /** How many commands the transaction queued. */
    public private(set) int $queued = 0;

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: NoSqlCode::TransactionFailed, message: $message, previous: $previous);
    }

    public static function queuedCommandFailed(int $queued, CommandFailedException $previous): self
    {
        $failure = new self('A command queued in the transaction failed; EXEC ran the other commands of the ' . $queued . ', and Redis does not roll them back.', $previous);
        $failure->queued = $queued;

        return $failure;
    }
}
