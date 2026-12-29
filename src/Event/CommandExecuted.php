<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Event;

// ── Event: CommandExecuted ───────────────────────────────────────────
// A command the store answered, and how long the round trip took.
// ─────────────────────────────────────────────────────────────────────

/**
 * Dispatched through PSR-14 by RedisKeyValueClient after each command
 * the store answered without an error: the command's name and the
 * milliseconds from send to reply. It carries no key and no value, so a
 * listener that logs or meters it cannot leak data; this is where the
 * logging, profiling and metrics of the 4.0.0 tarball's middleware
 * pipeline, which never saw a command, now attach (ADR-013).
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
 * use KaririCode\NoSql\Event\CommandExecuted;
 * use Psr\EventDispatcher\EventDispatcherInterface;
 *
 * $log = new class implements EventDispatcherInterface {
 *     public array $commands = [];
 *
 *     public function dispatch(object $event): object
 *     {
 *         if ($event instanceof CommandExecuted) {
 *             $this->commands[] = $event->command;
 *         }
 *
 *         return $event;
 *     }
 * };
 * // stands in for a Redis server: it answers as Redis would
 * $server = new class implements RedisConnection {
 *     public function connect(): void {}
 *     public function disconnect(): void {}
 *     public function isConnected(): bool { return true; }
 *     public function ping(): bool { return true; }
 *
 *     public function execute(string $command, array $arguments): array|string|int|bool|null
 *     {
 *         return 'open';
 *     }
 * };
 * $redis = new RedisKeyValueClient($server, events: $log);
 *
 * $redis->get('order:42');
 *
 * assert($log->commands === ['GET']);
 * ```
 *
 * References: ADR-013; PSR-14.
 *
 * @api
 */
final readonly class CommandExecuted
{
    public function __construct(
        public string $command,
        public float $durationMs,
    ) {}
}
