<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Event;

use KaririCode\NoSql\Exception\NoSqlException;

// ── Event: CommandFailed ─────────────────────────────────────────────
// A command that failed, the failure, and how long it took.
// ─────────────────────────────────────────────────────────────────────

/**
 * Dispatched through PSR-14 by RedisKeyValueClient when a command fails
 * at the store or on the way (an error reply, a broken connection),
 * before the exception reaches the caller. Like CommandExecuted it names
 * the command and not its keys or values; for an error reply the
 * exception's message names the error kind, and its `$reply` holds the
 * server's text, which can repeat keys and arguments.
 *
 * Preconditions: none.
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
 * use KaririCode\NoSql\Event\CommandFailed;
 * use KaririCode\NoSql\Exception\KeyValueCommandFailedException;
 * use KaririCode\NoSql\Exception\NoSqlException;
 * use Psr\EventDispatcher\EventDispatcherInterface;
 *
 * $metrics = new class implements EventDispatcherInterface {
 *     public array $errors = [];
 *
 *     public function dispatch(object $event): object
 *     {
 *         if ($event instanceof CommandFailed) {
 *             $this->errors[] = $event->command . ' ' . $event->exception->errorCode->value;
 *         }
 *
 *         return $event;
 *     }
 * };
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
 * try {
 *     (new RedisKeyValueClient($server, events: $metrics))->incr('name');
 * } catch (NoSqlException) {
 * }
 * assert($metrics->errors === ['INCR 6260']);
 * ```
 *
 * References: ADR-013; PSR-14.
 *
 * @api
 */
final readonly class CommandFailed
{
    public function __construct(
        public string $command,
        public float $durationMs,
        public NoSqlException $exception,
    ) {}
}
