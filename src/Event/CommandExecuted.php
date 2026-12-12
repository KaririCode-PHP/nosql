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
 *     $listeners->listen(CommandExecuted::class, static function (CommandExecuted $event) use ($logger): void {
 *         if ($event->durationMs > 50.0) {
 *             $logger->warning('Slow Redis command.', ['command' => $event->command, 'ms' => $event->durationMs]);
 *         }
 *     });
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
