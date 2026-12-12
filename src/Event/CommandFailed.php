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
 *     $listeners->listen(CommandFailed::class, static function (CommandFailed $event) use ($metrics): void {
 *         $metrics->increment('redis.errors', ['command' => $event->command, 'code' => $event->exception->errorCode->value]);
 *     });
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
