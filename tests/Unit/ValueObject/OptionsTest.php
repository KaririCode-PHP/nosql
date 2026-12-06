<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\ValueObject;

use Closure;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\ValueObject\Consumer;
use KaririCode\NoSql\ValueObject\Limit;
use KaririCode\NoSql\ValueObject\PendingRange;
use KaririCode\NoSql\ValueObject\StreamReadOptions;
use KaririCode\NoSql\ValueObject\StreamTrim;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Consumer::class)]
#[CoversClass(Limit::class)]
#[CoversClass(PendingRange::class)]
#[CoversClass(StreamReadOptions::class)]
#[CoversClass(StreamTrim::class)]
final class OptionsTest extends TestCase
{
    #[Test]
    public function theOptionsKeepWhatTheyWereGiven(): void
    {
        $limit = new Limit(offset: 0, count: -1);
        $trim = new StreamTrim(0);
        $consumer = new Consumer(group: 'billing', name: 'worker-1');
        $read = new StreamReadOptions(count: 1, blockMs: 0, noAck: true);
        $range = new PendingRange('1-0', '9-0', 1, 'worker-1');

        self::assertSame([0, -1], [$limit->offset, $limit->count]);
        self::assertSame([0, false], [$trim->maxLen, $trim->approximate]);
        self::assertTrue((new StreamTrim(10, approximate: true))->approximate);
        self::assertSame(['billing', 'worker-1'], [$consumer->group, $consumer->name]);
        self::assertSame([1, 0, true], [$read->count, $read->blockMs, $read->noAck]);
        self::assertSame([null, null, false], [(new StreamReadOptions())->count, (new StreamReadOptions())->blockMs, (new StreamReadOptions())->noAck]);
        self::assertSame(['1-0', '9-0', 1, 'worker-1'], [$range->start, $range->end, $range->count, $range->consumer]);
        self::assertSame(['-', '+', 10, null], [(new PendingRange())->start, (new PendingRange())->end, (new PendingRange())->count, (new PendingRange())->consumer]);
    }

    /** @param Closure(): object $build */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('outOfRange')]
    public function aValueOutOfRangeFailsWhenTheOptionIsBuilt(Closure $build, string $message): void
    {
        try {
            $build();
            self::fail('The value was accepted.');
        } catch (ArgumentException $error) {
            self::assertSame(NoSqlCode::InvalidArgument, $error->errorCode);
            self::assertSame('[NS_6264] ' . $message, $error->getMessage());
        }
    }

    /** @return iterable<string, array{Closure(): object, string}> */
    public static function outOfRange(): iterable
    {
        yield 'a negative offset' => [static fn(): Limit => new Limit(-1, 10), 'LIMIT: the offset must not be negative.'];
        yield 'a negative length' => [static fn(): StreamTrim => new StreamTrim(-1), 'MAXLEN: the maximum length must not be negative.'];
        yield 'a read of none' => [static fn(): StreamReadOptions => new StreamReadOptions(count: 0), 'XREADGROUP: the count must be at least 1.'];
        yield 'a negative wait' => [static fn(): StreamReadOptions => new StreamReadOptions(blockMs: -1), 'XREADGROUP: the time to block must not be negative.'];
        yield 'a pending range of none' => [static fn(): PendingRange => new PendingRange(count: 0), 'XPENDING: the count must be at least 1.'];
    }
}
