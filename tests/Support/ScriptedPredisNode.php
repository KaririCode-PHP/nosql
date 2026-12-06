<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Support;

use LogicException;
use Predis\Command\CommandInterface;
use Predis\Connection\NodeConnectionInterface;
use Predis\Connection\Parameters;
use Throwable;

/**
 * A Predis node connection that answers each command with the response a
 * test scripted, as Predis's own protocol handler would hand it over:
 * Status and Error objects, strings, integers, null and arrays. A real
 * Predis\Client runs on top of it, so the client's own handling of error
 * responses and of statuses is part of what the tests exercise.
 */
final class ScriptedPredisNode implements NodeConnectionInterface
{
    /** @var list<array{string, list<mixed>}> */
    public array $commands = [];

    public bool $connected = false;

    /** @var list<mixed> */
    private array $responses;

    public function __construct(mixed ...$responses)
    {
        $this->responses = array_values($responses);
    }

    #[\Override]
    public function connect(): void
    {
        $this->connected = true;
    }

    #[\Override]
    public function disconnect(): void
    {
        $this->connected = false;
    }

    #[\Override]
    public function isConnected(): bool
    {
        return $this->connected;
    }

    #[\Override]
    public function executeCommand(CommandInterface $command): mixed
    {
        $this->commands[] = [$command->getId(), array_values($command->getArguments())];

        if ($this->responses === []) {
            throw new LogicException('No response was scripted for ' . $command->getId() . '.');
        }

        $response = array_shift($this->responses);

        if ($response instanceof Throwable) {
            $this->connected = false;

            throw $response;
        }

        return $response;
    }

    #[\Override]
    public function writeRequest(CommandInterface $command): void
    {
        throw new LogicException('Not used: Predis\Client sends through executeCommand().');
    }

    #[\Override]
    public function readResponse(CommandInterface $command): mixed
    {
        throw new LogicException('Not used: Predis\Client sends through executeCommand().');
    }

    #[\Override]
    public function getParameters(): Parameters
    {
        return new Parameters(['host' => 'scripted', 'port' => 6379]);
    }

    #[\Override]
    public function __toString(): string
    {
        return 'scripted:6379';
    }

    #[\Override]
    public function getResource(): mixed
    {
        return null;
    }

    #[\Override]
    public function getClientId(): ?int
    {
        return null;
    }

    #[\Override]
    public function addConnectCommand(CommandInterface $command): void {}

    #[\Override]
    public function read(): mixed
    {
        return null;
    }

    #[\Override]
    public function write(string $buffer): void {}

    #[\Override]
    public function hasDataToRead(): bool
    {
        return false;
    }

    /** @return list<string> each command as one line: id and arguments */
    public function lines(): array
    {
        return array_map(
            static fn(array $command): string => trim($command[0] . ' ' . implode(' ', array_map(static fn(mixed $argument): string => is_scalar($argument) ? (string) $argument : get_debug_type($argument), $command[1]))),
            $this->commands,
        );
    }
}
