<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Core\Document;

use KaririCode\NoSql\Core\Document\Failures;
use KaririCode\NoSql\Core\Document\Operations;
use KaririCode\NoSql\Event\CommandExecuted;
use KaririCode\NoSql\Event\CommandFailed;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\InvalidDocumentArgumentException;
use KaririCode\NoSql\Exception\OperationTimedOutException;
use KaririCode\NoSql\Tests\Support\RecordingDispatcher;
use MongoDB\Driver\Exception\ExecutionTimeoutException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Operations::class)]
#[CoversClass(Failures::class)]
#[RequiresPhpExtension('mongodb')]
final class OperationsTest extends TestCase
{
    #[Test]
    public function aSuccessReturnsItsResultAndReportsItsNameAndDuration(): void
    {
        $events = new RecordingDispatcher();

        $result = (new Operations($events))->run('insertOne', static function (): int {
            usleep(2000);

            return 42;
        });

        $event = $events->events[0] ?? null;

        self::assertSame(42, $result);
        self::assertCount(1, $events->events);
        self::assertInstanceOf(CommandExecuted::class, $event);
        self::assertSame('insertOne', $event->command);
        self::assertGreaterThanOrEqual(2.0, $event->durationMs);
        self::assertLessThan(2000.0, $event->durationMs);
    }

    #[Test]
    public function aFailureIsCodedReportedAndThrown(): void
    {
        $events = new RecordingDispatcher();
        $cause = new ExecutionTimeoutException('operation exceeded time limit', 50);

        try {
            (new Operations($events))->run('find', static fn(): never => throw $cause);
        } catch (OperationTimedOutException $error) {
            self::assertSame($cause, $error->getPrevious());
            $event = $events->events[0] ?? null;
            self::assertInstanceOf(CommandFailed::class, $event);
            self::assertSame(['find', $error], [$event->command, $event->exception]);
            self::assertGreaterThanOrEqual(0.0, $event->durationMs);
        }
    }

    #[Test]
    public function aFailureOfThePackageIsReportedAsItIs(): void
    {
        $events = new RecordingDispatcher();
        $failure = InvalidDocumentArgumentException::noBulkOperations();

        try {
            (new Operations($events))->run('bulkWrite', static fn(): never => throw $failure, bulk: true);
        } catch (ArgumentException $error) {
            self::assertSame($failure, $error);
        }

        self::assertInstanceOf(CommandFailed::class, $events->events[0] ?? null);
        self::assertSame(7, (new Operations())->run('x', static fn(): int => 7));
    }
}
