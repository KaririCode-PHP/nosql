<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Core\Search;

use Closure;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use KaririCode\NoSql\Core\Search\Reply;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Reply::class)]
final class ReplyTest extends TestCase
{
    #[Test]
    public function eachFieldIsReadAsTheTypeAsked(): void
    {
        $reply = new Reply('search', ['s' => 'x', 'i' => 3, 'b' => false, 'f' => 1.5, 'n' => 2, 'm' => ['k' => 'v'], 'l' => [['a' => 1], ['a' => 2]], 'v' => [1, 'two']], status: 201);

        self::assertSame(['x', 3, false, 1.5, 2.0, null], [$reply->string('s'), $reply->int('i'), $reply->bool('b'), $reply->score('f'), $reply->score('n'), $reply->score('none')]);
        self::assertSame([['k' => 'v'], [], [1, 'two'], []], [$reply->map('m'), $reply->map('none'), $reply->list('v'), $reply->list('none')]);
        self::assertSame([['a' => 1], ['a' => 2]], array_map(static fn(Reply $element): array => $element->body, $reply->replies('l')));
        self::assertSame([201, 201, 201], [$reply->reply('m')->status, $reply->replies('l')[0]->status, $reply->reply('none')->status]);
        self::assertSame([], $reply->replies('none'));
    }

    /**
     * @param Closure(Reply): mixed $read
     */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('wrongTypes')]
    public function aFieldOfAnotherTypeIsUnexpected(Closure $read, string $message): void
    {
        $reply = new Reply('search', ['s' => 1, 'i' => '1', 'b' => 'true', 'f' => '1.5', 'm' => 'x', 'l' => ['a' => 1], 'r' => [1], 'n' => null], status: 200);

        $this->expectException(UnexpectedReplyException::class);
        $this->expectExceptionMessage($message);

        $read($reply);
    }

    /** @return iterable<string, array{Closure(Reply): mixed, string}> */
    public static function wrongTypes(): iterable
    {
        yield 'a number for a string' => [static fn(Reply $reply): string => $reply->string('s'), '[NS_6307] The reply to search is not a string at s: it is int.'];
        yield 'an absent string' => [static fn(Reply $reply): string => $reply->string('none'), '[NS_6307] The reply to search is not a string at none: it is null.'];
        yield 'a null string' => [static fn(Reply $reply): string => $reply->string('n'), 'is not a string at n'];
        yield 'a string for an integer' => [static fn(Reply $reply): int => $reply->int('i'), '[NS_6307] The reply to search is not an integer at i: it is a string of 1 bytes.'];
        yield 'a string for a boolean' => [static fn(Reply $reply): bool => $reply->bool('b'), '[NS_6307] The reply to search is not a boolean at b: it is a string of 4 bytes.'];
        yield 'an absent boolean' => [static fn(Reply $reply): bool => $reply->bool('none'), 'is not a boolean at none'];
        yield 'a string for a score' => [static fn(Reply $reply): ?float => $reply->score('f'), '[NS_6307] The reply to search is not a number at f: it is a string of 3 bytes.'];
        yield 'a string for an object' => [static fn(Reply $reply): array => $reply->map('m'), '[NS_6307] The reply to search is not an object at m: it is a string of 1 bytes.'];
        yield 'an object for a list' => [static fn(Reply $reply): array => $reply->list('l'), '[NS_6307] The reply to search is not a list at l: it is an array of 1 elements.'];
        yield 'an object for a list of objects' => [static fn(Reply $reply): array => $reply->replies('l'), '[NS_6307] The reply to search is not a list at l: it is an array of 1 elements.'];
        yield 'a list of numbers for a list of objects' => [static fn(Reply $reply): array => $reply->replies('r'), '[NS_6307] The reply to search is not a list of objects at r: it is an array of 1 elements.'];
    }
}
