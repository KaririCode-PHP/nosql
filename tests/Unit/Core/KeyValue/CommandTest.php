<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Core\KeyValue;

use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Core\KeyValue\Command;
use KaririCode\NoSql\Core\KeyValue\Key;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(Command::class)]
#[CoversClass(Key::class)]
final class CommandTest extends TestCase
{
    #[Test]
    public function keepsTheNameAndTheArgumentsInProtocolOrder(): void
    {
        $key = new Key('a');
        $command = new Command('ZADD', [$key, 1.5, 'm', 2, INF, -INF, '']);

        self::assertSame('ZADD', $command->name);
        self::assertSame([$key, 1.5, 'm', 2, INF, -INF, ''], $command->arguments);
        self::assertSame('a', $key->name);
        self::assertSame([], (new Command('PING'))->arguments);
    }

    #[Test]
    #[DataProvider('validNames')]
    public function acceptsTheNamesOfRedisCommandsAndModules(string $name): void
    {
        self::assertSame($name, (new Command($name))->name);
    }

    /** @return iterable<string, array{string}> */
    public static function validNames(): iterable
    {
        yield 'a command' => ['GET'];
        yield 'lower case' => ['hgetall'];
        yield 'a digit' => ['ZRANGESTORE2'];
        yield 'a module command with an underscore' => ['JSON_SET'];
        yield 'a hyphen' => ['X-CUSTOM'];
        yield 'one letter' => ['Q'];
    }

    #[Test]
    #[DataProvider('invalidNames')]
    public function refusesAMalformedName(string $name): void
    {
        $this->expectExceptionObject(ArgumentException::invalid('Command', 'the name must start with a letter and hold only letters, digits, "_" or "-".'));

        new Command($name);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidNames(): iterable
    {
        yield 'empty' => [''];
        yield 'a command and its arguments' => ['SET a b'];
        yield 'a leading digit' => ['1GET'];
        yield 'a trailing newline' => ["GET\n"];
        yield 'a pipe' => ['CLIENT|ID'];
        yield 'a leading hyphen' => ['-GET'];
    }

    #[Test]
    public function refusesArgumentsThatAreNotAList(): void
    {
        $this->expectExceptionObject(ArgumentException::invalid('SET', 'the arguments must be a list, in protocol order.'));

        /** @phpstan-ignore argument.type (the run-time check is the point) */
        new Command('SET', ['key' => new Key('a'), 'value' => 'v']);
    }

    #[Test]
    public function refusesNaN(): void
    {
        try {
            new Command('INCRBYFLOAT', [new Key('a'), NAN]);
            self::fail('NaN was accepted.');
        } catch (ArgumentException $error) {
            self::assertSame(NoSqlCode::InvalidArgument, $error->errorCode);
            self::assertSame('[NS_6264] INCRBYFLOAT: NaN is not a number Redis accepts.', $error->getMessage());
        }
    }

    #[Test]
    #[DataProvider('foreignArguments')]
    public function refusesAnArgumentOfAnotherType(mixed $argument, string $type): void
    {
        $this->expectExceptionObject(ArgumentException::invalid('SET', "an argument must be a string, an integer, a float or a Key; got {$type}."));

        /** @phpstan-ignore argument.type (the run-time check is the point) */
        new Command('SET', [new Key('a'), $argument]);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function foreignArguments(): iterable
    {
        yield 'null' => [null, 'null'];
        yield 'a boolean' => [true, 'bool'];
        yield 'an array' => [['v'], 'array'];
        yield 'an object' => [new stdClass(), 'stdClass'];
    }
}
