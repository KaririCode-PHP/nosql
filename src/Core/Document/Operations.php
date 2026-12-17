<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Document;

use Closure;
use KaririCode\NoSql\Event\CommandExecuted;
use KaririCode\NoSql\Event\CommandFailed;
use KaririCode\NoSql\Exception\NoSqlException;
use MongoDB\Driver\Exception\Exception as DriverException;
use Psr\EventDispatcher\EventDispatcherInterface;

// ── Document: Operations ─────────────────────────────────────────────
// Runs one MongoDB operation, times it and reports it, as a coded failure.
// ─────────────────────────────────────────────────────────────────────

/**
 * What every operation of the document client and the GridFS bucket
 * shares: call the library, turn its exception into the package's
 * (Failures), and dispatch one PSR-14 event, CommandExecuted or
 * CommandFailed, with the operation's name and its duration. The name
 * goes in the event, never a filter or a document (ADR-013).
 *
 * Preconditions: `$command` is the operation's native name.
 *
 * Thread-safety: as safe as the dispatcher it holds.
 *
 * Side effects: runs `$operation`; dispatches one event when a
 * dispatcher is set.
 *
 * Example:
 *
 *     $id = $operations->run('insertOne', fn(): mixed => $collection->insertOne($document)->getInsertedId());
 *
 * References: ADR-013; ADR-017; PSR-14.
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
    public function run(string $command, Closure $operation, bool $bulk = false): mixed
    {
        $started = hrtime(true);

        try {
            $result = $operation();
        } catch (DriverException|NoSqlException $error) {
            $failure = Failures::of(command: $command, error: $error, bulk: $bulk);
            $this->events?->dispatch(new CommandFailed(command: $command, durationMs: self::since($started), exception: $failure));

            throw $failure;
        }

        $this->events?->dispatch(new CommandExecuted($command, self::since($started)));

        return $result;
    }

    private static function since(int $started): float
    {
        return (float) (hrtime(true) - $started) / 1e6;
    }
}
