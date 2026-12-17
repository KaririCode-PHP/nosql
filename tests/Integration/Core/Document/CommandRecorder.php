<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Core\Document;

use MongoDB\Driver\Monitoring\CommandFailedEvent;
use MongoDB\Driver\Monitoring\CommandStartedEvent;
use MongoDB\Driver\Monitoring\CommandSubscriber;
use MongoDB\Driver\Monitoring\CommandSucceededEvent;

/**
 * Keeps each command the driver starts, as an array, so a test can see
 * what reached the server: the options set and the ones left out.
 */
final class CommandRecorder implements CommandSubscriber
{
    /** @var list<array<string, mixed>> */
    public array $commands = [];

    #[\Override]
    public function commandStarted(CommandStartedEvent $event): void
    {
        $command = [];

        foreach ((array) $event->getCommand() as $name => $value) {
            $command[(string) $name] = $value;
        }

        $this->commands[] = $command;
    }

    #[\Override]
    public function commandSucceeded(CommandSucceededEvent $event): void {}

    #[\Override]
    public function commandFailed(CommandFailedEvent $event): void {}
}
