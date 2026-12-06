<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Support;

use Psr\EventDispatcher\EventDispatcherInterface;

/** A PSR-14 dispatcher that keeps every event, in order. */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    #[\Override]
    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        return $event;
    }
}
