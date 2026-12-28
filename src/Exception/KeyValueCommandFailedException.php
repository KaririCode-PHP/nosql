<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;

// ── Exception: KeyValueCommandFailedException ────────────────────────
// An error reply of the key-value store (code 6260).
// ─────────────────────────────────────────────────────────────────────

/**
 * An error reply of the key-value store: its kind (`WRONGTYPE`) goes in
 * the message, its text, which can repeat keys and arguments, stays in
 * `$reply`.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Runtime failure, code NS_6260
 * (NoSqlCode::CommandFailed). Its private constructor fixes the code; each
 * named constructor states one rule. It implements CommandFailedException,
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
 * use KaririCode\NoSql\Exception\KeyValueCommandFailedException;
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
 *     $redis->incr('name');
 * } catch (KeyValueCommandFailedException $e) {
 *     $refused = $e->kind;
 * }
 * assert(isset($refused));
 * assert($refused === 'WRONGTYPE');
 * ```
 *
 * References: ADR-006; ADR-012; RESP error replies; KaririCode
 * Specification 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
final class KeyValueCommandFailedException extends RuntimeException implements CommandFailedException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    /** The server's text, which can repeat keys, ids and arguments; never part of the message. */
    public private(set) string $reply = '';

    /** The kind that opens the error reply (`WRONGTYPE`, `ERR`); empty when it opens with none. */
    public private(set) string $kind = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: NoSqlCode::CommandFailed, message: $message);
    }

    public static function errorReply(string $command, string $reply): self
    {
        $kind = preg_match(pattern: '/\A[A-Z][A-Z0-9_]{0,31}(?= |\z)/', subject: $reply, matches: $match) === 1 ? $match[0] : '';
        $failure = new self("{$command} failed: the server answered with an error reply" . ($kind === '' ? '' : " of kind {$kind}") . '.');
        $failure->command = $command;
        $failure->reply = $reply;
        $failure->kind = $kind;

        return $failure;
    }
}
