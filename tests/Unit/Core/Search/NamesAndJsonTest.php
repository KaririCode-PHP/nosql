<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Core\Search;

use KaririCode\NoSql\Core\Search\Json;
use KaririCode\NoSql\Core\Search\Names;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Names::class)]
#[CoversClass(Json::class)]
final class NamesAndJsonTest extends TestCase
{
    #[Test]
    public function aNameTheServersAcceptComesBackUnchanged(): void
    {
        foreach (['orders', 'orders-2026.12', 'a_b', '.hidden', 'açaí', str_repeat('a', 255)] as $name) {
            self::assertSame($name, Names::index('x', $name));
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aNameTheServersRefuseOrReadAsAPatternFails(): void
    {
        foreach (['', 'Orders', 'a*', 'a?', 'a,b', 'a b', "a\tb", 'a/b', 'a\\b', 'a"b', 'a<b', 'a>b', 'a|b', 'a#b', 'a:b', 'a%', 'logs-%2a', '%5fall', 'a%2cb', '-a', '_a', '+a', '.', '..', str_repeat('a', 256), str_repeat('é', 128), "\xFF"] as $name) {
            try {
                Names::index('deleteIndex', $name);
                self::fail("{$name} was accepted.");
            } catch (ArgumentException $error) {
                self::assertStringStartsWith('[NS_6306] deleteIndex: a name of an index, alias or template is lowercase', $error->getMessage());
            }
        }
    }

    #[Test]
    public function aTargetTakesNamesAndPatterns(): void
    {
        self::assertSame('orders', Names::target('search', 'orders'));
        self::assertSame('orders-*,archive', Names::target('search', ['orders-*', 'archive']));
        self::assertSame('*', Names::target('search', '*'));
        self::assertSame(str_repeat('a', 255), Names::target('search', str_repeat('a', 255)));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTargetRefusesWhatIsNotAListOfNames(): void
    {
        foreach ([[], ['a' => 'x'], ['a,b'], ['A'], [1], ['_all'], ['%5fall'], ['logs-%2a'], ['a%2cb'], ['-x'], [str_repeat('a', 256)], [str_repeat('é', 128)]] as $target) {
            try {
                Names::target('search', $target);
                self::fail('The target was accepted.');
            } catch (ArgumentException $error) {
                self::assertSame('[NS_6306] search: the target must be one or more index, alias or pattern names; a pattern may hold "*".', $error->getMessage());
            }
        }
    }

    #[Test]
    public function anIdIsEncodedForThePath(): void
    {
        self::assertSame('1042', Names::id('get', '1042'));
        self::assertSame('a%2Fb%20c%3F%23%25', Names::id('get', 'a/b c?#%'));
        self::assertSame('.a', Names::id('get', '.a'));
        self::assertSame(str_repeat('x', 512), Names::id('get', str_repeat('x', 512)));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anIdOutOfTheRulesFails(): void
    {
        foreach (['', '.', '..', str_repeat('x', 513), "\xFF"] as $id) {
            try {
                Names::id('get', $id);
                self::fail('The id was accepted.');
            } catch (ArgumentException $error) {
                self::assertSame('[NS_6306] get: an id is 1 to 512 bytes of UTF-8, and not "." or "..".', $error->getMessage());
            }
        }
    }

    #[Test]
    public function aBodyIsAJsonObject(): void
    {
        self::assertSame('{}', Json::object('x', []));
        self::assertSame('{"a":1.0,"b":"ç/é","c":{}}', Json::object('x', ['a' => 1.0, 'b' => 'ç/é', 'c' => (object) []]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aBodyThatIsAListOrCannotBeEncodedIsRefused(): void
    {
        try {
            Json::object('index', ['a', 'b']);
            self::fail('A list became the body.');
        } catch (ArgumentException $error) {
            self::assertSame('[NS_6306] index: a body must be a JSON object: an array with string keys.', $error->getMessage());
        }

        try {
            Json::object('index', ['a' => "\xFF"]);
            self::fail('Invalid UTF-8 became the body.');
        } catch (ArgumentException $error) {
            self::assertSame('[NS_6306] index: the body must encode as JSON: valid UTF-8, no resource, no NaN or infinity.', $error->getMessage());
            self::assertInstanceOf(\JsonException::class, $error->getPrevious());
        }
    }

    #[Test]
    public function anAnswerIsReadAsAnArray(): void
    {
        self::assertSame([], Json::answer('x', ''));
        self::assertSame([], Json::answer('x', '{}'));
        self::assertSame(['a' => [1, 2], 'b' => null], Json::answer('x', " \n{\"a\":[1,2],\"b\":null}"));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anAnswerThatIsNotAJsonObjectIsUnexpected(): void
    {
        foreach (['[1]' => 'a string of 3 bytes', '"x"' => 'a string of 3 bytes', '{"a":' => 'a string of 5 bytes', 'null' => 'a string of 4 bytes'] as $body => $description) {
            try {
                Json::answer('count', $body);
                self::fail("{$body} was read.");
            } catch (UnexpectedReplyException $error) {
                self::assertSame("[NS_6307] The reply to count is not a JSON object: it is {$description}.", $error->getMessage());
            }
        }
    }

    #[Test]
    public function anErrorAnswerThatIsNotJsonReadsAsEmpty(): void
    {
        self::assertSame([], Json::error('<html>Bad Gateway</html>'));
        self::assertSame([], Json::error('"text"'));
        self::assertSame(['error' => 'alias [x] missing'], Json::error('{"error":"alias [x] missing"}'));
    }
}
