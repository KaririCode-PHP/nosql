<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Support;

use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
use LogicException;
use Throwable;

/**
 * A RedisConnection that records every command and answers with the
 * replies a test scripted, in order; a scripted Throwable is thrown
 * instead. It stands for a driver whose replies are already in the
 * RedisConnection shape.
 */
final class RecordingConnection implements RedisConnection
{
    /** @var list<array{string, list<string>}> */
    public array $sent = [];

    public int $connects = 0;

    public int $disconnects = 0;

    public bool $healthy = true;

    /** @var list<bool|int|string|array<mixed>|Throwable|null> */
    private array $replies;

    /** @param bool|int|string|array<mixed>|Throwable|null ...$replies */
    public function __construct(bool|int|string|array|Throwable|null ...$replies)
    {
        $this->replies = array_values($replies);
    }

    /** @param bool|int|string|array<mixed>|Throwable|null ...$replies */
    public function script(bool|int|string|array|Throwable|null ...$replies): void
    {
        foreach ($replies as $reply) {
            $this->replies[] = $reply;
        }
    }

    #[\Override]
    public function connect(): void
    {
        ++$this->connects;
    }

    #[\Override]
    public function disconnect(): void
    {
        ++$this->disconnects;
    }

    #[\Override]
    public function isConnected(): bool
    {
        return $this->connects > $this->disconnects;
    }

    #[\Override]
    public function ping(): bool
    {
        return $this->healthy;
    }

    #[\Override]
    public function execute(string $command, array $arguments): bool|int|string|array|null
    {
        $this->sent[] = [$command, $arguments];

        if ($this->replies === []) {
            throw new LogicException('No reply was scripted for ' . $command . '.');
        }

        $reply = array_shift($this->replies);

        if ($reply instanceof Throwable) {
            throw $reply;
        }

        if ($reply === false || (is_array($reply) && !array_is_list($reply))) {
            throw new LogicException('A scripted reply must be in the RedisConnection shape.');
        }

        return $reply;
    }

    /** @return list<string> each command as one line: name and arguments */
    public function lines(): array
    {
        return array_map(static fn(array $sent): string => trim($sent[0] . ' ' . implode(' ', $sent[1])), $this->sent);
    }
}
