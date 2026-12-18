<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Core\KeyValue;

use Closure;
use KaririCode\NoSql\Core\KeyValue\Replies;
use KaririCode\NoSql\Enum\ReplyShape;
use KaririCode\NoSql\Exception\UnexpectedKeyValueReplyException;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use KaririCode\NoSql\ValueObject\PendingEntry;
use KaririCode\NoSql\ValueObject\StreamInfo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Replies::class)]
#[CoversClass(UnexpectedKeyValueReplyException::class)]
#[CoversClass(PendingEntry::class)]
#[CoversClass(StreamInfo::class)]
final class RepliesTest extends TestCase
{
    /** @param Closure(): mixed $decode */
    #[Test]
    #[DataProvider('validReplies')]
    public function decodesWhatTheCommandReferenceGives(Closure $decode, mixed $expected): void
    {
        self::assertSame(self::shape($expected), self::shape($decode()));
    }

    /** Values as nested arrays, objects by class and properties, so assertSame compares types at every depth. */
    private static function shape(mixed $value): mixed
    {
        return match (true) {
            is_object($value) => [$value::class => self::shape(get_object_vars($value))],
            is_array($value) => array_map(self::shape(...), $value),
            default => $value,
        };
    }

    /** @return iterable<string, array{Closure(): mixed, mixed}> */
    public static function validReplies(): iterable
    {
        yield 'an integer' => [static fn(): int => Replies::integer('X', -3), -3];
        yield 'one' => [static fn(): bool => Replies::boolean('X', 1), true];
        yield 'zero' => [static fn(): bool => Replies::boolean('X', 0), false];
        yield 'a string' => [static fn(): string => Replies::string('X', ''), ''];
        yield 'nil as a string' => [static fn(): ?string => Replies::nullableString('X', null), null];
        yield 'a string or nil' => [static fn(): ?string => Replies::nullableString('X', 'v'), 'v'];
        yield 'nil as an integer' => [static fn(): ?int => Replies::nullableInteger('X', null), null];
        yield 'an integer or nil' => [static fn(): ?int => Replies::nullableInteger('X', 0), 0];
        yield 'a decimal' => [static fn(): float => Replies::float('X', '-1.25'), -1.25];
        yield 'a whole number' => [static fn(): float => Replies::float('X', '7'), 7.0];
        yield 'an exponent' => [static fn(): float => Replies::float('X', '1.5e3'), 1500.0];
        yield 'inf' => [static fn(): float => Replies::float('X', 'inf'), INF];
        yield '+inf' => [static fn(): float => Replies::float('X', '+inf'), INF];
        yield '-inf' => [static fn(): float => Replies::float('X', '-inf'), -INF];
        yield 'INF in capitals' => [static fn(): float => Replies::float('X', '-INF'), -INF];
        yield 'nil as a float' => [static fn(): ?float => Replies::nullableFloat('X', null), null];
        yield 'a float or nil' => [static fn(): ?float => Replies::nullableFloat('X', '0.5'), 0.5];
        yield 'a list' => [static fn(): array => Replies::values('X', [true, null, 1, 'a', ['b']]), [true, null, 1, 'a', ['b']]];
        yield 'strings' => [static fn(): array => Replies::strings('X', ['a', 'b']), ['a', 'b']];
        yield 'no strings' => [static fn(): array => Replies::strings('X', []), []];
        yield 'strings and nils' => [static fn(): array => Replies::nullableStrings('X', ['a', null]), ['a', null]];
        yield 'integers' => [static fn(): array => Replies::integers('X', [1, -2]), [1, -2]];
        yield 'pairs' => [static fn(): array => Replies::map('X', ['a', '1', 'b', '2']), ['a' => '1', 'b' => '2']];
        yield 'no pairs' => [static fn(): array => Replies::map('X', []), []];
        yield 'a decimal field' => [static fn(): array => Replies::map('X', ['10', 'v']), [10 => 'v']];
        yield 'scores' => [static fn(): array => Replies::scores('X', ['a', '1.5', 'b', '-inf']), ['a' => 1.5, 'b' => -INF]];
        yield 'entries' => [static fn(): array => Replies::entries('X', [['1-0', ['f', 'v']], ['2-0', null]]), ['1-0' => ['f' => 'v'], '2-0' => []]];
        yield 'nil streams' => [static fn(): array => Replies::streams('X', null), []];
        yield 'streams' => [static fn(): array => Replies::streams('X', [['s', [['1-0', ['f', 'v']]]], ['t', []]]), [['s', ['1-0' => ['f' => 'v']]], ['t', []]]];
        yield 'a scan page' => [static fn(): array => Replies::scanPage('X', ['18446744073709551615', ['a']]), ['18446744073709551615', ['a']]];
        yield 'the last scan page' => [static fn(): array => Replies::scanPage('X', ['0', []]), ['0', []]];
        yield 'pending entries' => [static fn(): array => Replies::pending('X', [['1-0', 'c', 10, 1], ['2-0', 'd', 0, 3]]), [new PendingEntry(id: '1-0', consumer: 'c', idleMs: 10, deliveries: 1), new PendingEntry(id: '2-0', consumer: 'd', idleMs: 0, deliveries: 3)]];
        yield 'stream info with fields it ignores' => [
            static fn(): StreamInfo => Replies::streamInfo('X', ['entries-added', 9, 'length', 1, 'groups', 2, 'last-generated-id', '5-0', 'first-entry', ['5-0', []], 'last-entry', ['5-0', []], 'max-deleted-entry-id', '0-0']),
            new StreamInfo(length: 1, groups: 2, lastGeneratedId: '5-0', firstEntryId: '5-0', lastEntryId: '5-0'),
        ];
        yield 'stream info whose entries carry only an id' => [
            static fn(): StreamInfo => Replies::streamInfo('X', ['length', 1, 'groups', 0, 'last-generated-id', '5-0', 'first-entry', ['5-0'], 'last-entry', ['5-0']]),
            new StreamInfo(length: 1, groups: 0, lastGeneratedId: '5-0', firstEntryId: '5-0', lastEntryId: '5-0'),
        ];
        yield 'info' => [static fn(): array => Replies::info('X', "# Server\nredis_version:7.4.0\nos:Linux 6.1\n\n# Clients\nconnected_clients:3\n"), ['redis_version' => '7.4.0', 'os' => 'Linux 6.1', 'connected_clients' => '3']];
        yield 'empty info' => [static fn(): array => Replies::info('X', ''), []];
        yield 'time' => [static fn(): array => Replies::time('X', ['1700000000', '999999']), [1700000000, 999999]];
    }

    #[Test]
    public function aStatusIsTrueOrItsText(): void
    {
        Replies::status('SET', true);
        Replies::status('SET', 'OK');
        Replies::queued(command: 'MULTI', reply: 'QUEUED');
        Replies::queued(command: 'MULTI', reply: true);

        $this->expectExceptionObject(UnexpectedKeyValueReplyException::forCommand(command: 'SET', expected: ReplyShape::StatusOk, reply: 'QUEUED'));

        Replies::status('SET', 'QUEUED');
    }

    /** @param Closure(): mixed $decode */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('invalidReplies')]
    public function refusesAReplyOfAnotherShape(Closure $decode, string $message): void
    {
        try {
            $decode();
            self::fail('The reply was accepted.');
        } catch (UnexpectedReplyException $error) {
            self::assertSame('[NS_6261] ' . $message, $error->getMessage());
        }
    }

    /** @return iterable<string, array{Closure(): mixed, string}> */
    public static function invalidReplies(): iterable
    {
        yield 'a string for an integer' => [static fn(): int => Replies::integer('INCR', '1'), 'The reply to INCR is not an integer: it is a string of 1 bytes.'];
        yield 'nil for an integer' => [static fn(): int => Replies::integer('INCR', null), 'The reply to INCR is not an integer: it is null.'];
        yield 'two for a flag' => [static fn(): bool => Replies::boolean('EXPIRE', 2), 'The reply to EXPIRE is not the integer 0 or 1: it is int.'];
        yield 'true for a flag' => [static fn(): bool => Replies::boolean('EXPIRE', true), 'The reply to EXPIRE is not the integer 0 or 1: it is bool.'];
        yield 'nil for a string' => [static fn(): string => Replies::string('GETRANGE', null), 'The reply to GETRANGE is not a string: it is null.'];
        yield 'a list for a string or nil' => [static fn(): ?string => Replies::nullableString('GET', ['a', 'b']), 'The reply to GET is not a string or nil: it is an array of 2 elements.'];
        yield 'a status for a string or nil' => [static fn(): ?string => Replies::nullableString('GET', true), 'The reply to GET is not a string or nil: it is bool.'];
        yield 'a string for an integer or nil' => [static fn(): ?int => Replies::nullableInteger('ZRANK', '0'), 'The reply to ZRANK is not an integer or nil: it is a string of 1 bytes.'];
        yield 'an integer for a number' => [static fn(): float => Replies::float('INCRBYFLOAT', 3), 'The reply to INCRBYFLOAT is not a number: it is int.'];
        yield 'a word for a number' => [static fn(): float => Replies::float('ZSCORE', 'nan'), 'The reply to ZSCORE is not a number: it is a string of 3 bytes.'];
        yield 'a padded number' => [static fn(): float => Replies::float('ZSCORE', '1.5x'), 'The reply to ZSCORE is not a number: it is a string of 4 bytes.'];
        yield 'a string for a list' => [static fn(): array => Replies::values('EXEC', 'OK'), 'The reply to EXEC is not a list: it is a string of 2 bytes.'];
        yield 'a map for a list' => [static fn(): array => Replies::values('EXEC', ['a' => 1]), 'The reply to EXEC is not a list: it is an array of 1 elements.'];
        yield 'a number in a list of strings' => [static fn(): array => Replies::strings('LRANGE', ['a', 1]), 'The reply to LRANGE is not a list of strings: it is an array of 2 elements.'];
        yield 'nil for a list of strings' => [static fn(): array => Replies::strings('LRANGE', null), 'The reply to LRANGE is not a list of strings: it is null.'];
        yield 'a number among strings and nils' => [static fn(): array => Replies::nullableStrings('MGET', [null, 2]), 'The reply to MGET is not a list of strings and nils: it is an array of 2 elements.'];
        yield 'a string for strings and nils' => [static fn(): array => Replies::nullableStrings('MGET', 'a'), 'The reply to MGET is not a list of strings and nils: it is a string of 1 bytes.'];
        yield 'a string in a list of integers' => [static fn(): array => Replies::integers('HTTL', [1, '2']), 'The reply to HTTL is not a list of integers: it is an array of 2 elements.'];
        yield 'nil for integers' => [static fn(): array => Replies::integers('HTTL', null), 'The reply to HTTL is not a list of integers: it is null.'];
        yield 'an odd list of pairs' => [static fn(): array => Replies::map('HGETALL', ['a', '1', 'b']), 'The reply to HGETALL is not a list of pairs: it is an array of 3 elements.'];
        yield 'a score that is not a number' => [static fn(): array => Replies::scores('ZRANGE', ['a', 'high']), 'The reply to ZRANGE is not a number: it is a string of 4 bytes.'];
        yield 'an entry without fields' => [static fn(): array => Replies::entries('XRANGE', [['1-0']]), 'The reply to XRANGE is not a list of stream entries: it is an array of 1 elements.'];
        yield 'an entry with a numeric id' => [static fn(): array => Replies::entries('XRANGE', [[1, []]]), 'The reply to XRANGE is not a list of stream entries: it is an array of 1 elements.'];
        yield 'an entry that is a string' => [static fn(): array => Replies::entries('XRANGE', ['1-0']), 'The reply to XRANGE is not a list of stream entries: it is an array of 1 elements.'];
        yield 'an entry keyed by name' => [static fn(): array => Replies::entries('XRANGE', [['id' => '1-0', 'fields' => []]]), 'The reply to XRANGE is not a list of stream entries: it is an array of 1 elements.'];
        yield 'an entry with three parts' => [static fn(): array => Replies::entries('XRANGE', [['1-0', [], 'x']]), 'The reply to XRANGE is not a list of stream entries: it is an array of 1 elements.'];
        yield 'nil entries' => [static fn(): array => Replies::entries('XRANGE', null), 'The reply to XRANGE is not a list of stream entries: it is null.'];
        yield 'entries with odd fields' => [static fn(): array => Replies::entries('XRANGE', [['1-0', ['f']]]), 'The reply to XRANGE is not a list of pairs: it is an array of 1 elements.'];
        yield 'a stream without entries' => [static fn(): array => Replies::streams('XREAD', [['s']]), 'The reply to XREAD is not a list of streams: it is an array of 1 elements.'];
        yield 'a stream with a numeric name' => [static fn(): array => Replies::streams('XREAD', [[7, []]]), 'The reply to XREAD is not a list of streams: it is an array of 1 elements.'];
        yield 'a stream that is a string' => [static fn(): array => Replies::streams('XREAD', ['s']), 'The reply to XREAD is not a list of streams: it is an array of 1 elements.'];
        yield 'a stream keyed by name' => [static fn(): array => Replies::streams('XREAD', [['name' => 's', 'entries' => []]]), 'The reply to XREAD is not a list of streams: it is an array of 1 elements.'];
        yield 'a stream with three parts' => [static fn(): array => Replies::streams('XREAD', [['s', [], []]]), 'The reply to XREAD is not a list of streams: it is an array of 1 elements.'];
        yield 'streams that are a string' => [static fn(): array => Replies::streams('XREAD', 's'), 'The reply to XREAD is not a list of streams: it is a string of 1 bytes.'];
        yield 'a page without a cursor' => [static fn(): array => Replies::scanPage('SCAN', [['a']]), 'The reply to SCAN is not a cursor and a page: it is an array of 1 elements.'];
        yield 'a numeric cursor' => [static fn(): array => Replies::scanPage('SCAN', [0, []]), 'The reply to SCAN is not a cursor and a page: it is an array of 2 elements.'];
        yield 'a cursor that is not a number' => [static fn(): array => Replies::scanPage('SCAN', ['-1', []]), 'The reply to SCAN is not a cursor and a page: it is an array of 2 elements.'];
        yield 'a page with three parts' => [static fn(): array => Replies::scanPage('SCAN', ['0', [], []]), 'The reply to SCAN is not a cursor and a page: it is an array of 3 elements.'];
        yield 'a page that is a string' => [static fn(): array => Replies::scanPage('SCAN', 'a'), 'The reply to SCAN is not a cursor and a page: it is a string of 1 bytes.'];
        yield 'a page of numbers' => [static fn(): array => Replies::scanPage('SCAN', ['0', [1]]), 'The reply to SCAN is not a list of strings: it is an array of 1 elements.'];
        yield 'a pending entry with three parts' => [static fn(): array => Replies::pending('XPENDING', [['1-0', 'c', 1]]), 'The reply to XPENDING is not a list of pending entries: it is an array of 1 elements.'];
        yield 'a pending entry with a string idle time' => [static fn(): array => Replies::pending('XPENDING', [['1-0', 'c', '1', 1]]), 'The reply to XPENDING is not a list of pending entries: it is an array of 1 elements.'];
        yield 'a pending entry with a string count' => [static fn(): array => Replies::pending('XPENDING', [['1-0', 'c', 1, '1']]), 'The reply to XPENDING is not a list of pending entries: it is an array of 1 elements.'];
        yield 'a pending entry with a numeric id' => [static fn(): array => Replies::pending('XPENDING', [[1, 'c', 1, 1]]), 'The reply to XPENDING is not a list of pending entries: it is an array of 1 elements.'];
        yield 'a pending entry with a numeric consumer' => [static fn(): array => Replies::pending('XPENDING', [['1-0', 2, 1, 1]]), 'The reply to XPENDING is not a list of pending entries: it is an array of 1 elements.'];
        yield 'a pending entry that is a string' => [static fn(): array => Replies::pending('XPENDING', ['1-0']), 'The reply to XPENDING is not a list of pending entries: it is an array of 1 elements.'];
        yield 'a pending entry keyed by name' => [static fn(): array => Replies::pending('XPENDING', [['id' => '1-0', 'consumer' => 'c', 'idle' => 1, 'count' => 1]]), 'The reply to XPENDING is not a list of pending entries: it is an array of 1 elements.'];
        yield 'stream info without a length' => [static fn(): StreamInfo => Replies::streamInfo('XINFO STREAM', ['groups', 0, 'last-generated-id', '0-0']), 'The reply to XINFO STREAM is not an integer: it is null.'];
        yield 'stream info with a dangling field' => [static fn(): StreamInfo => Replies::streamInfo('XINFO STREAM', ['length', 1, 'groups', 0, 'last-generated-id']), 'The reply to XINFO STREAM is not a string: it is null.'];
        yield 'stream info with a first entry that is a string' => [static fn(): StreamInfo => Replies::streamInfo('XINFO STREAM', ['length', 1, 'groups', 0, 'last-generated-id', '1-0', 'first-entry', '1-0']), 'The reply to XINFO STREAM is not a string: it is null.'];
        yield 'stream info with an empty last entry' => [static fn(): StreamInfo => Replies::streamInfo('XINFO STREAM', ['length', 1, 'groups', 0, 'last-generated-id', '1-0', 'last-entry', []]), 'The reply to XINFO STREAM is not a string: it is null.'];
        yield 'stream info that is a string' => [static fn(): StreamInfo => Replies::streamInfo('XINFO STREAM', 'x'), 'The reply to XINFO STREAM is not the fields of a stream: it is a string of 1 bytes.'];
        yield 'info that is a list' => [static fn(): array => Replies::info('INFO', []), 'The reply to INFO is not a string: it is an array of 0 elements.'];
        yield 'time with one part' => [static fn(): array => Replies::time('TIME', ['1']), 'The reply to TIME is not seconds and microseconds: it is an array of 1 elements.'];
        yield 'time with signed seconds' => [static fn(): array => Replies::time('TIME', ['-1', '0']), 'The reply to TIME is not seconds and microseconds: it is an array of 2 elements.'];
        yield 'time with a word for microseconds' => [static fn(): array => Replies::time('TIME', ['1', 'x']), 'The reply to TIME is not seconds and microseconds: it is an array of 2 elements.'];
    }

    #[Test]
    public function streamInfoReadsFieldNamesOnlyAtEvenPositions(): void
    {
        // A value equal to a field name must not be read as that field.
        $info = Replies::streamInfo('XINFO STREAM', ['last-generated-id', 'length', 'length', 3, 'groups', 0]);

        self::assertSame(3, $info->length);
        self::assertSame('length', $info->lastGeneratedId);
    }
}
