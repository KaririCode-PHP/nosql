<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Core\Document;

use KaririCode\NoSql\Core\Document\Names;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\NoSqlCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Names::class)]
final class NamesTest extends TestCase
{
    #[Test]
    public function aNameMongoDbAcceptsComesBackUnchanged(): void
    {
        self::assertSame('users', Names::collection('insertOne', 'users'));
        self::assertSame('audit.2026', Names::collection('insertOne', 'audit.2026'));
        self::assertSame('pedidos_ação', Names::collection('insertOne', 'pedidos_ação'));
        self::assertSame(str_repeat('c', 255), Names::collection('insertOne', str_repeat('c', 255)));
        self::assertSame('mysystem.users', Names::collection('insertOne', 'mysystem.users'));
        self::assertSame('address.city', Names::field('distinct', 'address.city'));
        self::assertSame(str_repeat('f', 1024), Names::field('distinct', str_repeat('f', 1024)));
        self::assertSame('a$b', Names::field('distinct', 'a$b'));
        self::assertSame('invoices.2026_v-1', Names::bucket('GridFsBucket', 'invoices.2026_v-1'));
        self::assertSame(str_repeat('b', 64), Names::bucket('GridFsBucket', str_repeat('b', 64)));
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('refusedCollections')]
    public function aCollectionNameMongoDbRefusesFailsBeforeSending(string $name): void
    {
        try {
            Names::collection('insertOne', $name);
            self::fail('The name was accepted.');
        } catch (ArgumentException $error) {
            self::assertSame(NoSqlCode::InvalidDocumentArgument, $error->errorCode);
            self::assertSame('[NS_6226] insertOne: a collection name must be 1 to 255 bytes of UTF-8, with no NUL or "$", outside "system.".', $error->getMessage());
        }
    }

    /** @return iterable<string, array{string}> */
    public static function refusedCollections(): iterable
    {
        yield 'empty' => [''];
        yield '256 bytes' => [str_repeat('c', 256)];
        yield 'a NUL' => ["users\x00"];
        yield 'a dollar' => ['users$old'];
        yield 'a system collection' => ['system.users'];
        yield 'invalid UTF-8' => ["users\xC3"];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('refusedFields')]
    public function aFieldPathThatIsEmptyOrAnOperatorFails(string $field): void
    {
        $this->expectException(ArgumentException::class);
        $this->expectExceptionMessage('[NS_6226] distinct: a field path must be 1 to 1024 bytes of UTF-8, with no NUL, and not start with "$".');

        Names::field('distinct', $field);
    }

    /** @return iterable<string, array{string}> */
    public static function refusedFields(): iterable
    {
        yield 'empty' => [''];
        yield 'an operator' => ['$where'];
        yield '1025 bytes' => [str_repeat('f', 1025)];
        yield 'a NUL' => ["email\x00"];
        yield 'invalid UTF-8' => ["email\xC3"];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('refusedBuckets')]
    public function aBucketNameOutsideTheAllowedCharactersFails(string $name): void
    {
        $this->expectException(ArgumentException::class);
        $this->expectExceptionMessage('[NS_6226] GridFsBucket: a bucket name must be 1 to 64 letters, digits, ".", "_" or "-".');

        Names::bucket('GridFsBucket', $name);
    }

    /** @return iterable<string, array{string}> */
    public static function refusedBuckets(): iterable
    {
        yield 'empty' => [''];
        yield '65 characters' => [str_repeat('b', 65)];
        yield 'a space' => ['my files'];
        yield 'a dollar' => ['files$'];
    }
}
