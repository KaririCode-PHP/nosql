<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\ValueObject;

use Closure;
use KaririCode\NoSql\Enum\ReturnDocument;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\ValueObject\AggregateOptions;
use KaririCode\NoSql\ValueObject\BulkOperation;
use KaririCode\NoSql\ValueObject\BulkWriteResult;
use KaririCode\NoSql\ValueObject\FindAndModifyOptions;
use KaririCode\NoSql\ValueObject\FindOptions;
use KaririCode\NoSql\ValueObject\IndexOptions;
use KaririCode\NoSql\ValueObject\UpdateResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AggregateOptions::class)]
#[CoversClass(BulkOperation::class)]
#[CoversClass(BulkWriteResult::class)]
#[CoversClass(FindAndModifyOptions::class)]
#[CoversClass(FindOptions::class)]
#[CoversClass(IndexOptions::class)]
#[CoversClass(UpdateResult::class)]
final class DocumentOptionsTest extends TestCase
{
    #[Test]
    public function theDefaultsChangeNothing(): void
    {
        $find = new FindOptions();
        $modify = new FindAndModifyOptions();
        $index = new IndexOptions();
        $aggregate = new AggregateOptions();

        self::assertSame([[], [], 0, 0, null, null], [$find->projection, $find->sort, $find->limit, $find->skip, $find->maxTimeMs, $find->hint]);
        self::assertSame([ReturnDocument::Before, false, [], [], null], [$modify->returnDocument, $modify->upsert, $modify->projection, $modify->sort, $modify->maxTimeMs]);
        self::assertSame([null, false, false, null, []], [$index->name, $index->unique, $index->sparse, $index->expireAfterSeconds, $index->partialFilterExpression]);
        self::assertSame([false, null], [$aggregate->allowDiskUse, $aggregate->maxTimeMs]);
    }

    #[Test]
    public function theLimitsOfEachOptionAreAccepted(): void
    {
        self::assertSame(1, (new FindOptions(maxTimeMs: 1))->maxTimeMs);
        self::assertSame(1, (new AggregateOptions(maxTimeMs: 1))->maxTimeMs);
        self::assertSame(1, (new FindAndModifyOptions(maxTimeMs: 1))->maxTimeMs);
        self::assertSame(str_repeat('i', 127), (new IndexOptions(name: str_repeat('i', 127)))->name);
        self::assertSame(0, (new IndexOptions(expireAfterSeconds: 0))->expireAfterSeconds);
        self::assertSame('email_1', (new FindOptions(hint: 'email_1'))->hint);
    }

    /** @param Closure(): object $build */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('outOfRange')]
    public function aValueOutOfRangeFailsBeforeAnythingIsSent(Closure $build, string $message): void
    {
        try {
            $build();
            self::fail('The value was accepted.');
        } catch (ArgumentException $error) {
            self::assertSame(NoSqlCode::InvalidDocumentArgument, $error->errorCode);
            self::assertSame('[NS_6226] ' . $message, $error->getMessage());
        }
    }

    /** @return iterable<string, array{Closure(): object, string}> */
    public static function outOfRange(): iterable
    {
        yield 'a negative limit' => [static fn(): object => new FindOptions(limit: -1), 'find: the limit and the skip must be 0 or more.'];
        yield 'a negative skip' => [static fn(): object => new FindOptions(skip: -1), 'find: the limit and the skip must be 0 or more.'];
        yield 'a find time limit of zero' => [static fn(): object => new FindOptions(maxTimeMs: 0), 'find: the time limit must be at least 1 millisecond.'];
        yield 'an empty hint' => [static fn(): object => new FindOptions(hint: ''), 'find: the hint must name an index.'];
        yield 'an aggregation time limit of zero' => [static fn(): object => new AggregateOptions(maxTimeMs: 0), 'aggregate: the time limit must be at least 1 millisecond.'];
        yield 'a find-and-modify time limit of zero' => [static fn(): object => new FindAndModifyOptions(maxTimeMs: 0), 'findOneAndModify: the time limit must be at least 1 millisecond.'];
        yield 'an empty index name' => [static fn(): object => new IndexOptions(name: ''), 'createIndex: the index name must be 1 to 127 bytes, with no NUL.'];
        yield 'an index name of 128 bytes' => [static fn(): object => new IndexOptions(name: str_repeat('i', 128)), 'createIndex: the index name must be 1 to 127 bytes, with no NUL.'];
        yield 'an index name with a NUL' => [static fn(): object => new IndexOptions(name: "email\x00"), 'createIndex: the index name must be 1 to 127 bytes, with no NUL.'];
        yield 'a negative expiry' => [static fn(): object => new IndexOptions(expireAfterSeconds: -1), 'createIndex: the expiry must be 0 or more seconds.'];
    }

    #[Test]
    public function eachBulkOperationKeepsItsNativeNameAndItsArguments(): void
    {
        $filter = ['email' => 'ana@example.com'];
        $update = ['$set' => ['active' => false]];

        self::assertSame(['insertOne', [], ['a' => 1], false], self::fields(BulkOperation::insertOne(['a' => 1])));
        self::assertSame(['updateOne', $filter, $update, true], self::fields(BulkOperation::updateOne($filter, $update, upsert: true)));
        self::assertSame(['updateOne', $filter, $update, false], self::fields(BulkOperation::updateOne($filter, $update)));
        self::assertSame(['updateMany', $filter, $update, true], self::fields(BulkOperation::updateMany($filter, $update, upsert: true)));
        self::assertSame(['updateMany', $filter, $update, false], self::fields(BulkOperation::updateMany($filter, $update)));
        self::assertSame(['replaceOne', $filter, ['b' => 2], true], self::fields(BulkOperation::replaceOne($filter, ['b' => 2], upsert: true)));
        self::assertSame(['replaceOne', $filter, ['b' => 2], false], self::fields(BulkOperation::replaceOne($filter, ['b' => 2])));
        self::assertSame(['deleteOne', $filter, [], false], self::fields(BulkOperation::deleteOne($filter)));
        self::assertSame(['deleteMany', $filter, [], false], self::fields(BulkOperation::deleteMany($filter)));
    }

    #[Test]
    public function theResultsHoldWhatTheServerReported(): void
    {
        $update = new UpdateResult(matchedCount: 1, modifiedCount: 0);
        $bulk = new BulkWriteResult(1, 2, 3, 4, 5);

        self::assertSame([1, 0, null], [$update->matchedCount, $update->modifiedCount, $update->upsertedId]);
        self::assertSame([1, 2, 3, 4, 5, [], []], [$bulk->insertedCount, $bulk->matchedCount, $bulk->modifiedCount, $bulk->deletedCount, $bulk->upsertedCount, $bulk->insertedIds, $bulk->upsertedIds]);
    }

    /** @return array{string, array<string, mixed>, array<array-key, mixed>, bool} */
    private static function fields(BulkOperation $operation): array
    {
        return [$operation->operation, $operation->filter, $operation->document, $operation->upsert];
    }
}
