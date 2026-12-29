<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: RefusedUnderPrefixException ───────────────────────────
// A command that reaches every key, under a prefix (code 6265).
// ─────────────────────────────────────────────────────────────────────

/**
 * DBSIZE or FLUSHDB while the client works under a key prefix: the command
 * reaches every key of the database, not only the prefixed ones.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Validation failure, code NS_6265
 * (NoSqlCode::RefusedUnderPrefix). Its private constructor fixes the code;
 * each named constructor states one rule. It implements ArgumentException,
 * so a catch of that name takes it with the other failures of its block.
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
 * use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
 * use KaririCode\NoSql\Exception\RefusedUnderPrefixException;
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
 *         return true;
 *     }
 * };
 * $redis = new RedisKeyValueClient($server, prefix: 'app:');
 *
 * try {
 *     $redis->flushDb();
 * } catch (RefusedUnderPrefixException $e) {
 *     $refused = $e->prefix;
 * }
 * assert(isset($refused));
 * assert($refused === 'app:');
 * ```
 *
 * References: ADR-015; KaririCode Specification 4.8.1 §8.4; ADR-006,
 * ADR-022.
 *
 * @api
 */
final class RefusedUnderPrefixException extends ValidationException implements ArgumentException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    /** The key prefix of the client. */
    public private(set) string $prefix = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: NoSqlCode::RefusedUnderPrefix, message: $message);
    }

    public static function forCommand(string $command, string $prefix): self
    {
        $failure = new self($command . ' is refused while the client works under the key prefix ' . self::quote($prefix) . ': it reaches every key of the database, not only the prefixed ones.');
        $failure->command = $command;
        $failure->prefix = $prefix;

        return $failure;
    }
}
