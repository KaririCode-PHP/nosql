<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Search;

use Closure;
use KaririCode\NoSql\Event\CommandExecuted;
use KaririCode\NoSql\Event\CommandFailed;
use KaririCode\NoSql\Exception\NoSqlException;
use Psr\EventDispatcher\EventDispatcherInterface;

// ── Search: Operations ───────────────────────────────────────────────
// Runs one search operation, times it and reports it.
// ─────────────────────────────────────────────────────────────────────

/**
 * What every operation of the search client shares: run the exchange
 * with the cluster and dispatch one PSR-14 event, CommandExecuted or
 * CommandFailed, with the operation's name and its duration. The name
 * goes in the event, never an index, an id, a document or a query
 * (ADR-013).
 *
 * Preconditions: `$command` is the operation's name.
 *
 * Thread-safety: as safe as the dispatcher it holds.
 *
 * Side effects: runs `$operation`; dispatches one event when a
 * dispatcher is set.
 *
 * Example:
 *
 *     $count = $operations->run('count', fn(): int => $this->exchange(...)->int('count'));
 *
 * References: ADR-013; ADR-020; PSR-14.
 *
 * @internal
 */
final readonly class Operations
{
    public function __construct(
        private ?EventDispatcherInterface $events = null,
    ) {}

    /**
     * @template T
     *
     * @param Closure(): T $operation
     *
     * @return T
     *
     * @throws NoSqlException for any failure of the operation
     */
    public function run(string $command, Closure $operation): mixed
    {
        $started = hrtime(true);

        try {
            $result = $operation();
        } catch (NoSqlException $error) {
            $this->events?->dispatch(new CommandFailed(command: $command, durationMs: self::since($started), exception: $error));

            throw $error;
        }

        $this->events?->dispatch(new CommandExecuted($command, self::since($started)));

        return $result;
    }

    private static function since(int $started): float
    {
        return (float) (hrtime(true) - $started) / 1e6;
    }
}
