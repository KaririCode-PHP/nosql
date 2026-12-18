<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Core\Document;

use KaririCode\NoSql\Core\Document\Failures;
use KaririCode\NoSql\Core\Document\MongoDocumentClient;
use KaririCode\NoSql\Core\Document\Names;
use KaririCode\NoSql\Core\Document\Operations;
use KaririCode\NoSql\Core\Driver\Document\MongoDbConnection;
use KaririCode\NoSql\Enum\ReturnDocument;
use KaririCode\NoSql\Event\CommandExecuted;
use KaririCode\NoSql\Event\CommandFailed;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\BulkWriteFailedException;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\DocumentCommandFailedException;
use KaririCode\NoSql\Exception\DuplicateKeyException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Exception\OperationTimedOutException;
use KaririCode\NoSql\Exception\WriteConcernException;
use KaririCode\NoSql\ValueObject\AggregateOptions;
use KaririCode\NoSql\ValueObject\BulkOperation;
use KaririCode\NoSql\ValueObject\FindAndModifyOptions;
use KaririCode\NoSql\ValueObject\FindOptions;
use KaririCode\NoSql\ValueObject\IndexOptions;
use KaririCode\NoSql\ValueObject\WriteConcern;
use MongoDB\BSON\ObjectId;
use MongoDB\Builder\Pipeline;
use MongoDB\Builder\Query;
use MongoDB\Builder\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(MongoDocumentClient::class)]
#[CoversClass(Operations::class)]
#[CoversClass(Failures::class)]
#[CoversClass(Names::class)]
final class MongoDocumentClientTest extends MongoDbTestCase
{
    // ── Writes ───────────────────────────────────────────────────────────

    #[Test]
    public function aDocumentGoesInAndComesBackAsArrays(): void
    {
        $id = $this->mongo->insertOne('users', ['email' => 'ana@example.com', 'address' => ['city' => 'Crato'], 'tags' => ['a', 'b']]);
        $given = $this->mongo->insertOne('users', ['_id' => 'bia', 'email' => 'bia@example.com']);

        self::assertInstanceOf(ObjectId::class, $id);
        self::assertSame('bia', $given);
        self::assertEquals(['_id' => $id, 'email' => 'ana@example.com', 'address' => ['city' => 'Crato'], 'tags' => ['a', 'b']], $this->mongo->findOne('users', ['_id' => $id]));
        self::assertNull($this->mongo->findOne('users', ['email' => 'nobody@example.com']));
    }

    #[Test]
    public function insertManyReturnsTheIdsInOrder(): void
    {
        $ids = $this->mongo->insertMany('users', [['_id' => 3, 'n' => 1], ['_id' => 1, 'n' => 2], ['n' => 3]]);

        self::assertSame([3, 1], array_slice($ids, 0, 2));
        self::assertInstanceOf(ObjectId::class, $ids[2]);
        self::assertSame(3, $this->mongo->countDocuments('users'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aDuplicateInsideInsertManyKeepsWhatTookEffect(): void
    {
        $this->mongo->insertOne('users', ['_id' => 2]);

        try {
            $this->mongo->insertMany('users', [['_id' => 1], ['_id' => 2], ['_id' => 3]], ordered: false);
            self::fail('The duplicate was accepted.');
        } catch (BulkWriteFailedException $error) {
            self::assertSame(NoSqlCode::BulkWriteFailed, $error->errorCode);
            self::assertSame([1 => 11000], $error->failures);
            self::assertSame(2, $error->result?->insertedCount);
            self::assertSame('insertMany', $error->command);
        }

        try {
            $this->mongo->insertMany('ordered', [['_id' => 1], ['_id' => 1], ['_id' => 2]]);
            self::fail('The duplicate was accepted.');
        } catch (BulkWriteFailedException $error) {
            self::assertSame([1 => 11000], $error->failures);
            self::assertSame(1, $error->result?->insertedCount);
            self::assertSame(1, $this->mongo->countDocuments('ordered'));
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEmptyOrKeyedListOfDocumentsIsRefusedBeforeSending(): void
    {
        foreach ([[], [1 => ['a' => 1]]] as $documents) {
            try {
                /** @phpstan-ignore argument.type (the run-time check is the point) */
                $this->mongo->insertMany('users', $documents);
                self::fail('The list was accepted.');
            } catch (ArgumentException $error) {
                self::assertSame('[NS_6226] insertMany: the documents must be a list of at least one.', $error->getMessage());
            }
        }

        self::assertSame([], $this->events->events);
    }

    #[Test]
    public function updatesCountWhatTheyMatchedAndChanged(): void
    {
        $this->mongo->insertMany('users', [['_id' => 1, 'active' => true], ['_id' => 2, 'active' => true], ['_id' => 3, 'active' => false]]);

        $one = $this->mongo->updateOne('users', ['active' => true], ['$set' => ['active' => false]]);
        $many = $this->mongo->updateMany('users', ['active' => false], ['$set' => ['active' => false]]);
        $upsert = $this->mongo->updateOne('users', ['_id' => 9], ['$set' => ['active' => true]], upsert: true);
        $missing = $this->mongo->updateMany('users', ['_id' => 10], ['$set' => ['active' => true]]);
        $pipeline = $this->mongo->updateMany('users', ['_id' => ['$in' => [1, 2]]], [['$set' => ['copy' => '$active']]]);

        self::assertSame([1, 1, null], [$one->matchedCount, $one->modifiedCount, $one->upsertedId]);
        self::assertSame([2, 0, null], [$many->matchedCount, $many->modifiedCount, $many->upsertedId]);
        self::assertSame([0, 0, 9], [$upsert->matchedCount, $upsert->modifiedCount, $upsert->upsertedId]);
        self::assertSame([0, 0, null], [$missing->matchedCount, $missing->modifiedCount, $missing->upsertedId]);
        self::assertSame(2, $pipeline->modifiedCount);
        self::assertSame(2, $this->mongo->updateMany('users', ['_id' => ['$in' => [5, 6]]], ['$set' => ['x' => 1]], upsert: true)->matchedCount + 2);
        self::assertNull($this->mongo->updateOne('users', ['_id' => 11], ['$set' => ['active' => true]])->upsertedId);
        self::assertNull($this->mongo->replaceOne('users', ['_id' => 12], ['active' => true])->upsertedId);
        self::assertSame(0, $this->mongo->countDocuments('users', ['_id' => ['$in' => [11, 12]]]));
    }

    #[Test]
    public function aReplacementSwapsTheWholeDocument(): void
    {
        $this->mongo->insertOne('users', ['_id' => 1, 'email' => 'ana@example.com', 'active' => true]);

        $replaced = $this->mongo->replaceOne('users', ['_id' => 1], ['email' => 'ana@example.org']);
        $upserted = $this->mongo->replaceOne('users', ['_id' => 2], ['email' => 'bia@example.com'], upsert: true);
        $missing = $this->mongo->replaceOne('users', ['_id' => 3], ['email' => 'cris@example.com']);

        self::assertSame([1, 1], [$replaced->matchedCount, $replaced->modifiedCount]);
        self::assertSame(['_id' => 1, 'email' => 'ana@example.org'], $this->mongo->findOne('users', ['_id' => 1]));
        self::assertSame(2, $upserted->upsertedId);
        self::assertSame([0, null], [$missing->matchedCount, $missing->upsertedId]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anUpdateWithoutOperatorsAndAReplacementWithOneAreRefused(): void
    {
        $this->mongo->insertOne('users', ['_id' => 1, 'email' => 'ana@example.com']);

        foreach ([
            'updateOne' => fn(): mixed => $this->mongo->updateOne('users', ['_id' => 1], ['email' => 'x']),
            'updateMany' => fn(): mixed => $this->mongo->updateMany('users', ['_id' => 1], ['email' => 'x']),
            'replaceOne' => fn(): mixed => $this->mongo->replaceOne('users', ['_id' => 1], ['$set' => ['email' => 'x']]),
        ] as $command => $write) {
            try {
                $write();
                self::fail($command . ' was sent.');
            } catch (ArgumentException $error) {
                self::assertSame(NoSqlCode::InvalidDocumentArgument, $error->errorCode);
                self::assertSame("[NS_6226] {$command}: the MongoDB library refused an argument before sending it; the previous exception says which.", $error->getMessage());
                self::assertInstanceOf(\MongoDB\Exception\InvalidArgumentException::class, $error->getPrevious());
            }
        }

        self::assertSame(['_id' => 1, 'email' => 'ana@example.com'], $this->mongo->findOne('users', ['_id' => 1]));
    }

    #[Test]
    public function deletesCountWhatTheyRemoved(): void
    {
        $this->mongo->insertMany('users', [['_id' => 1, 'g' => 'a'], ['_id' => 2, 'g' => 'a'], ['_id' => 3, 'g' => 'b']]);

        self::assertSame(1, $this->mongo->deleteOne('users', ['g' => 'a']));
        self::assertSame(0, $this->mongo->deleteOne('users', ['g' => 'z']));
        self::assertSame(2, $this->mongo->deleteMany('users', []));
        self::assertSame(0, $this->mongo->deleteMany('users', []));
    }

    #[Test]
    public function aBulkWriteRunsEveryKindAndCountsThem(): void
    {
        $this->mongo->insertMany('users', [['_id' => 1, 'n' => 1], ['_id' => 2, 'n' => 2], ['_id' => 3, 'n' => 3], ['_id' => 4, 'n' => 4]]);

        $result = $this->mongo->bulkWrite('users', [
            BulkOperation::insertOne(['_id' => 5, 'n' => 5]),
            BulkOperation::updateOne(['_id' => 1], ['$inc' => ['n' => 10]]),
            BulkOperation::updateMany(['n' => ['$gte' => 3]], ['$set' => ['big' => true]]),
            BulkOperation::replaceOne(['_id' => 2], ['n' => 20]),
            BulkOperation::updateOne(['_id' => 7], ['$set' => ['n' => 7]], upsert: true),
            BulkOperation::deleteOne(['_id' => 4]),
            BulkOperation::deleteMany(['big' => true, '_id' => ['$gt' => 4]]),
        ]);

        self::assertSame([1, 6, 6, 2, 1], [$result->insertedCount, $result->matchedCount, $result->modifiedCount, $result->deletedCount, $result->upsertedCount]);
        self::assertSame([0 => 5], $result->insertedIds);
        self::assertSame([4 => 7], $result->upsertedIds);
        self::assertSame(['_id' => 2, 'n' => 20], $this->mongo->findOne('users', ['_id' => 2]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aBulkWriteWithRefusalsReportsThemByPosition(): void
    {
        $this->mongo->insertOne('users', ['_id' => 1]);

        try {
            $this->mongo->bulkWrite('users', [
                BulkOperation::insertOne(['_id' => 2]),
                BulkOperation::insertOne(['_id' => 1]),
                BulkOperation::updateOne(['_id' => 2], ['$set' => ['n' => 1]]),
                BulkOperation::insertOne(['_id' => 2]),
            ], ordered: false);
            self::fail('The duplicates were accepted.');
        } catch (BulkWriteFailedException $error) {
            self::assertSame([1 => 11000, 3 => 11000], $error->failures);
            self::assertSame([1, 1, 1], [$error->result?->insertedCount, $error->result?->matchedCount, $error->result?->modifiedCount]);
            self::assertSame('bulkWrite', $error->command);
            self::assertInstanceOf(CommandFailed::class, $this->events->events[1] ?? null);
        }
    }

    #[Test]
    public function eachKindOfABulkWriteActsAsItsNameSays(): void
    {
        $this->mongo->insertMany('users', array_map(static fn(int $n): array => ['_id' => $n, 'g' => ['a', 'b', 'c'][intdiv($n - 1, 2)]], range(1, 6)));

        $result = $this->mongo->bulkWrite('users', [
            BulkOperation::updateOne(['g' => 'a'], ['$set' => ['one' => true]]),
            BulkOperation::deleteOne(['g' => 'b']),
            BulkOperation::replaceOne(['g' => 'c'], ['g' => 'replaced']),
        ]);

        self::assertSame([2, 2, 1], [$result->matchedCount, $result->modifiedCount, $result->deletedCount]);
        self::assertSame([1, 1, 1, 1, 1], [
            $this->mongo->countDocuments('users', ['one' => true]),
            $this->mongo->countDocuments('users', ['g' => 'a', 'one' => ['$exists' => false]]),
            $this->mongo->countDocuments('users', ['g' => 'b']),
            $this->mongo->countDocuments('users', ['g' => 'c']),
            $this->mongo->countDocuments('users', ['g' => 'replaced']),
        ]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anOrderedBulkWriteStopsAtTheFirstRefusal(): void
    {
        $this->mongo->insertOne('users', ['_id' => 1]);

        try {
            $this->mongo->bulkWrite('users', [BulkOperation::insertOne(['_id' => 2]), BulkOperation::insertOne(['_id' => 1]), BulkOperation::insertOne(['_id' => 3])]);
            self::fail('The duplicate was accepted.');
        } catch (BulkWriteFailedException $error) {
            self::assertSame([1 => 11000], $error->failures);
            self::assertSame(1, $error->result?->insertedCount);
        }

        self::assertNull($this->mongo->findOne('users', ['_id' => 3]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aBulkWriteNeedsAListOfOperations(): void
    {
        foreach ([[], [1 => BulkOperation::deleteOne([])]] as $operations) {
            try {
                /** @phpstan-ignore argument.type (the run-time check is the point) */
                $this->mongo->bulkWrite('users', $operations);
                self::fail('The operations were accepted.');
            } catch (ArgumentException $error) {
                self::assertSame('[NS_6226] bulkWrite: the operations must be a list of at least one.', $error->getMessage());
            }
        }

        $this->expectExceptionMessage('[NS_6226] bulkWrite: each operation must be a BulkOperation.');

        /** @phpstan-ignore argument.type (the run-time check is the point) */
        $this->mongo->bulkWrite('users', [['insertOne' => [['a' => 1]]]]);
    }

    // ── Reads ────────────────────────────────────────────────────────────

    #[Test]
    public function findAppliesEveryOption(): void
    {
        $this->mongo->insertMany('items', array_map(static fn(int $n): array => ['_id' => $n, 'n' => $n, 'group' => $n % 2], range(1, 10)));
        $this->mongo->createIndex('items', ['group' => 1], new IndexOptions(name: 'by_group'));

        $found = iterator_to_array($this->mongo->find('items', ['group' => 0], new FindOptions(
            projection: ['_id' => 0, 'n' => 1],
            sort: ['n' => -1],
            limit: 2,
            skip: 1,
            maxTimeMs: 5000,
            hint: 'by_group',
        )), false);

        self::assertSame([['n' => 8], ['n' => 6]], $found);
        self::assertSame(['n' => 10], $this->mongo->findOne('items', [], new FindOptions(projection: ['_id' => 0, 'n' => 1], sort: ['n' => -1])));
        self::assertCount(10, iterator_to_array($this->mongo->find('items'), false));
        self::assertCount(10, iterator_to_array($this->mongo->find('items', [], new FindOptions()), false));
    }

    #[Test]
    public function findRunsWhenIterationStartsAndReadsEveryBatch(): void
    {
        $this->mongo->insertMany('items', array_map(static fn(int $n): array => ['_id' => $n], range(1, 250)));
        $this->events->events = [];

        $cursor = $this->mongo->find('items', [], new FindOptions(sort: ['_id' => 1]));

        self::assertSame([], $this->events->events);
        self::assertSame(range(1, 250), array_column(iterator_to_array($cursor, false), '_id'));
        self::assertSame([CommandExecuted::class . ':find'], $this->eventNames());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aQueryPastItsTimeLimitStopsOnTheServer(): void
    {
        $this->mongo->insertOne('slow', ['_id' => 1]);
        $sleep = ['$where' => 'sleep(300) || true'];

        try {
            iterator_to_array($this->mongo->find('slow', $sleep, new FindOptions(maxTimeMs: 20)));
            self::fail('The query was not stopped.');
        } catch (OperationTimedOutException $error) {
            self::assertSame(NoSqlCode::OperationTimedOut, $error->errorCode);
            self::assertSame('find', $error->command);
        }

        $this->expectException(OperationTimedOutException::class);
        iterator_to_array($this->mongo->aggregate('slow', [
            ['$match' => ['$expr' => ['$function' => ['body' => 'function () { sleep(300); return true; }', 'args' => [], 'lang' => 'js']]]],
        ], new AggregateOptions(maxTimeMs: 20)));
    }

    #[Test]
    public function countsAndDistinctValues(): void
    {
        $this->mongo->insertMany('users', [['city' => 'Crato'], ['city' => 'Juazeiro'], ['city' => 'Crato'], ['other' => true]]);

        self::assertSame(2, $this->mongo->countDocuments('users', ['city' => 'Crato']));
        self::assertSame(4, $this->mongo->countDocuments('users'));
        self::assertSame(4, $this->mongo->estimatedDocumentCount('users'));
        self::assertSame(0, $this->mongo->estimatedDocumentCount('nothing'));
        self::assertSame(['Crato', 'Juazeiro'], $this->mongo->distinct('users', 'city'));
        self::assertSame(['Juazeiro'], $this->mongo->distinct('users', 'city', ['city' => ['$ne' => 'Crato']]));
    }

    #[Test]
    public function anAggregationTakesArraysOrTheLibrarysBuilder(): void
    {
        $this->mongo->insertMany('orders', [['city' => 'Crato', 'total' => 10], ['city' => 'Crato', 'total' => 5], ['city' => 'Juazeiro', 'total' => 7]]);

        $arrays = iterator_to_array($this->mongo->aggregate('orders', [
            ['$group' => ['_id' => '$city', 'total' => ['$sum' => '$total']]],
            ['$sort' => ['_id' => 1]],
        ], new AggregateOptions(allowDiskUse: true)), false);
        $builder = iterator_to_array($this->mongo->aggregate('orders', new Pipeline(
            Stage::match(city: Query::eq('Juazeiro')),
            Stage::project(_id: 0, total: 1),
        )), false);

        self::assertSame([['_id' => 'Crato', 'total' => 15], ['_id' => 'Juazeiro', 'total' => 7]], $arrays);
        self::assertSame([['total' => 7]], $builder);
        self::assertCount(3, iterator_to_array($this->mongo->aggregate('orders', []), false));
    }

    #[Test]
    public function aggregationOptionsReachTheServerOnlyWhenSet(): void
    {
        $this->mongo->insertOne('orders', ['total' => 10]);

        $commands = $this->commandsSent(function (): void {
            iterator_to_array($this->mongo->aggregate('orders', [['$sort' => ['total' => 1]]]));
            iterator_to_array($this->mongo->aggregate('orders', [['$sort' => ['total' => 1]]], new AggregateOptions()));
            iterator_to_array($this->mongo->aggregate('orders', [['$sort' => ['total' => 1]]], new AggregateOptions(allowDiskUse: false, maxTimeMs: 5000)));
        });

        $sent = array_map(
            static fn(array $command): array => array_intersect_key($command, ['allowDiskUse' => true, 'maxTimeMS' => true]),
            array_values(array_filter($commands, static fn(array $command): bool => isset($command['aggregate']))),
        );

        self::assertSame([[], [], ['allowDiskUse' => false, 'maxTimeMS' => 5000]], $sent);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aPipelineMustBeAListOfStages(): void
    {
        foreach ([['$match' => []], [['$match' => []], 'stage']] as $pipeline) {
            try {
                /** @phpstan-ignore argument.type (the run-time check is the point) */
                $this->mongo->aggregate('orders', $pipeline);
                self::fail('The pipeline was accepted.');
            } catch (ArgumentException $error) {
                self::assertSame('[NS_6226] aggregate: the pipeline must be a list of stages, each an array.', $error->getMessage());
            }
        }
    }

    // ── Find and modify ──────────────────────────────────────────────────

    #[Test]
    public function findOneAndUpdateReturnsTheVersionAskedFor(): void
    {
        $this->mongo->insertMany('counters', [['_id' => 'a', 'value' => 1], ['_id' => 'b', 'value' => 5]]);

        $before = $this->mongo->findOneAndUpdate('counters', ['_id' => 'a'], ['$inc' => ['value' => 1]]);
        $after = $this->mongo->findOneAndUpdate('counters', ['_id' => 'a'], ['$inc' => ['value' => 1]], new FindAndModifyOptions(returnDocument: ReturnDocument::After));
        $created = $this->mongo->findOneAndUpdate('counters', ['_id' => 'c'], ['$inc' => ['value' => 1]], new FindAndModifyOptions(returnDocument: ReturnDocument::After, upsert: true, projection: ['_id' => 0]));
        $sorted = $this->mongo->findOneAndUpdate('counters', ['value' => ['$gt' => 0]], ['$set' => ['top' => true]], new FindAndModifyOptions(sort: ['value' => -1], maxTimeMs: 5000));

        self::assertSame(['_id' => 'a', 'value' => 1], $before);
        self::assertSame(['_id' => 'a', 'value' => 3], $after);
        self::assertSame(['value' => 1], $created);
        self::assertSame(['_id' => 'b', 'value' => 5], $sorted);
        self::assertNull($this->mongo->findOneAndUpdate('counters', ['_id' => 'z'], ['$inc' => ['value' => 1]]));
    }

    #[Test]
    public function findOneAndReplaceAndFindOneAndDelete(): void
    {
        $this->mongo->insertMany('users', [['_id' => 1, 'v' => 1], ['_id' => 2, 'v' => 2]]);

        self::assertSame(['_id' => 1, 'v' => 1], $this->mongo->findOneAndReplace('users', ['_id' => 1], ['v' => 10]));
        self::assertSame(['_id' => 1, 'v' => 11], $this->mongo->findOneAndReplace('users', ['_id' => 1], ['v' => 11], new FindAndModifyOptions(returnDocument: ReturnDocument::After)));
        self::assertSame(['v' => 11], $this->mongo->findOneAndDelete('users', [], new FindAndModifyOptions(projection: ['_id' => 0], sort: ['v' => -1])));
        self::assertSame(['_id' => 2, 'v' => 2], $this->mongo->findOneAndDelete('users', ['_id' => 2]));
        self::assertNull($this->mongo->findOneAndDelete('users', ['_id' => 2]));
        self::assertSame(0, $this->mongo->countDocuments('users'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function findOneAndDeleteRefusesOptionsThatMeanNothingForADeletion(): void
    {
        $this->mongo->insertOne('users', ['_id' => 1]);

        foreach ([new FindAndModifyOptions(upsert: true), new FindAndModifyOptions(returnDocument: ReturnDocument::After)] as $options) {
            try {
                $this->mongo->findOneAndDelete('users', ['_id' => 1], $options);
                self::fail('The options were accepted.');
            } catch (ArgumentException $error) {
                self::assertSame('[NS_6226] findOneAndDelete: it returns the deleted document: After and an upsert do not apply.', $error->getMessage());
            }
        }

        self::assertSame(1, $this->mongo->countDocuments('users'));
    }

    // ── Indexes and collections ──────────────────────────────────────────

    #[Test]
    public function indexesAreCreatedListedAndDropped(): void
    {
        $this->mongo->createCollection('users');

        self::assertSame('email_1', $this->mongo->createIndex('users', ['email' => 1], new IndexOptions(unique: true)));
        self::assertSame('by_city', $this->mongo->createIndex('users', ['city' => 1, 'name' => -1], new IndexOptions(name: 'by_city', sparse: true)));
        self::assertSame('createdAt_1', $this->mongo->createIndex('users', ['createdAt' => 1], new IndexOptions(expireAfterSeconds: 60, partialFilterExpression: ['active' => true])));
        self::assertSame('name_text', $this->mongo->createIndex('users', ['name' => 'text']));

        $indexes = array_column($this->mongo->listIndexes('users'), null, 'name');

        self::assertSame(['_id_', 'email_1', 'by_city', 'createdAt_1', 'name_text'], array_keys($indexes));
        self::assertTrue($indexes['email_1']['unique'] ?? null);
        self::assertTrue($indexes['by_city']['sparse'] ?? null);
        self::assertSame(['city' => 1, 'name' => -1], $indexes['by_city']['key'] ?? null);
        self::assertSame(60, $indexes['createdAt_1']['expireAfterSeconds'] ?? null);
        self::assertSame(['active' => true], $indexes['createdAt_1']['partialFilterExpression'] ?? null);
        self::assertArrayNotHasKey('unique', $indexes['name_text']);

        $this->mongo->dropIndex('users', 'by_city');

        self::assertNotContains('by_city', array_column($this->mongo->listIndexes('users'), 'name'));
        self::assertSame([], $this->mongo->listIndexes('missing'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aListOfIndexesTheServerRefusesIsACodedFailure(): void
    {
        $this->mongo->createCollection('users');
        $this->failPoint(['mode' => ['times' => 1], 'data' => ['failCommands' => ['listIndexes'], 'errorCode' => 13]]);

        $this->expectException(CommandFailedException::class);
        $this->expectExceptionMessage('[NS_6220] listIndexes failed: the server answered with error 13 (Unauthorized).');

        $this->mongo->listIndexes('users');
    }

    #[Test]
    #[Group('fail-closed')]
    public function anIndexNeedsKeysAndDropIndexDropsOneNamedIndex(): void
    {
        $this->mongo->insertOne('users', ['_id' => 1]);

        try {
            $this->mongo->createIndex('users', []);
            self::fail('An index without keys was sent.');
        } catch (ArgumentException $error) {
            self::assertSame('[NS_6226] createIndex: an index needs at least one key.', $error->getMessage());
        }

        foreach (['*', '_id_', '', "a\x00"] as $name) {
            try {
                $this->mongo->dropIndex('users', $name);
                self::fail("dropIndex('{$name}') was sent.");
            } catch (ArgumentException $error) {
                self::assertSame('[NS_6226] dropIndex: the name must be one index other than "_id_"; "*" would drop them all.', $error->getMessage());
            }
        }

        self::assertSame(['_id_'], array_column($this->mongo->listIndexes('users'), 'name'));
        self::assertSame([], $this->events->events === [] ? [] : array_filter($this->eventNames(), static fn(string $name): bool => str_contains($name, 'dropIndex')));
    }

    #[Test]
    public function collectionsAreCreatedListedAndDropped(): void
    {
        $this->mongo->createCollection('users');
        $this->mongo->createCollection('orders');
        $this->mongo->createCollection('orders');

        $names = $this->mongo->listCollectionNames();
        sort($names);

        self::assertSame(['orders', 'users'], $names);

        $this->mongo->dropCollection('orders');
        $this->mongo->dropCollection('orders');

        self::assertSame(['users'], $this->mongo->listCollectionNames());
    }

    #[Test]
    #[Group('fail-closed')]
    public function everyOperationChecksTheCollectionNameBeforeSending(): void
    {
        $calls = [
            'insertOne' => fn(): mixed => $this->mongo->insertOne('system.users', []),
            'listIndexes' => fn(): mixed => $this->mongo->listIndexes('a$b'),
            'createCollection' => function (): void {
                $this->mongo->createCollection('');
            },
            'dropCollection' => function (): void {
                $this->mongo->dropCollection("a\x00");
            },
            'distinct' => fn(): mixed => $this->mongo->distinct('users', '$where'),
        ];

        foreach ($calls as $command => $call) {
            try {
                $call();
                self::fail($command . ' was sent.');
            } catch (ArgumentException $error) {
                self::assertStringStartsWith("[NS_6226] {$command}: ", $error->getMessage());
            }
        }

        self::assertSame([], $this->events->events);
    }

    // ── Commands ─────────────────────────────────────────────────────────

    #[Test]
    public function anyCommandRunsAndItsReplyComesBack(): void
    {
        $this->mongo->insertMany('users', [['_id' => 1], ['_id' => 2], ['_id' => 3]]);

        $reply = $this->mongo->runCommand(['ping' => 1]);
        $stats = $this->mongo->runCommand(['dbStats' => 1, 'scale' => 1]);
        $found = $this->mongo->runCommand(['find' => 'users', 'filter' => ['_id' => ['$gt' => 1]], 'batchSize' => 1]);

        self::assertCount(1, $reply);
        self::assertEquals(1, $reply[0]['ok'] ?? null);
        self::assertSame(self::DATABASE, $stats[0]['db'] ?? null);
        self::assertSame([['_id' => 2], ['_id' => 3]], $found);
        self::assertSame([CommandExecuted::class . ':insertMany', CommandExecuted::class . ':ping', CommandExecuted::class . ':dbStats', CommandExecuted::class . ':find'], $this->eventNames());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCommandTheServerRefusesCarriesItsCodeAndName(): void
    {
        try {
            $this->mongo->runCommand(['noSuchCommand' => 1]);
            self::fail('The command was accepted.');
        } catch (DocumentCommandFailedException $error) {
            self::assertSame('[NS_6220] noSuchCommand failed: the server answered with error 59 (CommandNotFound).', $error->getMessage());
            self::assertSame([59, 'noSuchCommand'], [$error->serverCode, $error->command]);
        }

        try {
            iterator_to_array($this->mongo->find('users', ['email' => ['$nope' => 1]]));
            self::fail('The filter was accepted.');
        } catch (CommandFailedException $error) {
            self::assertSame('[NS_6220] find failed: the server answered with error 2 (BadValue).', $error->getMessage());
            self::assertSame('unknown operator: $nope', $error->reply);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCommandMustStartWithItsName(): void
    {
        foreach ([[], ['bad name' => 1], [0 => 'ping'], ['1st' => 1]] as $command) {
            try {
                /** @phpstan-ignore argument.type (the run-time check is the point) */
                $this->mongo->runCommand($command);
                self::fail('The command was sent.');
            } catch (ArgumentException $error) {
                self::assertSame('[NS_6226] runCommand: the command must start with its name, a key of letters, digits and "_".', $error->getMessage());
            }
        }
    }

    // ── Failures ─────────────────────────────────────────────────────────

    #[Test]
    #[Group('fail-closed')]
    public function aDuplicateKeyIsAConflict(): void
    {
        $this->mongo->createIndex('users', ['email' => 1], new IndexOptions(unique: true));
        $this->mongo->insertOne('users', ['email' => 'ana@example.com']);

        foreach ([
            'insertOne' => fn(): mixed => $this->mongo->insertOne('users', ['email' => 'ana@example.com']),
            'updateOne' => fn(): mixed => $this->mongo->updateOne('users', ['email' => 'bia@example.com'], ['$set' => ['email' => 'ana@example.com']], upsert: true),
        ] as $command => $write) {
            try {
                $write();
                self::fail('The duplicate was accepted.');
            } catch (DuplicateKeyException $error) {
                self::assertSame("[NS_6221] {$command} failed: the write would repeat a value of a unique index.", $error->getMessage());
                self::assertStringContainsString('E11000', $error->reply);
                self::assertSame($command, $error->command);
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aWriteConcernTheReplicaSetCannotMeetFailsAfterTheWrite(): void
    {
        $mongo = new MongoDocumentClient(new MongoDbConnection(self::params(new WriteConcern(w: 50, timeoutMs: 100))));

        try {
            $mongo->insertOne('orders', ['_id' => 1]);
            self::fail('The write concern was met.');
        } catch (WriteConcernException $error) {
            self::assertSame(NoSqlCode::WriteConcernFailed, $error->errorCode);
            self::assertSame(100, $error->serverCode);
            self::assertSame('insertOne', $error->command);
        }

        self::assertSame(1, $this->mongo->countDocuments('orders'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aValueBsonCannotEncodeIsRefused(): void
    {
        $stream = fopen('php://memory', 'rb');

        $this->expectException(ArgumentException::class);
        $this->expectExceptionMessage('[NS_6226] insertOne: the MongoDB library refused an argument before sending it; the previous exception says which.');

        $this->mongo->insertOne('users', ['file' => $stream]);
    }

    #[Test]
    public function eachOperationReportsOneEventWithItsName(): void
    {
        $this->mongo->insertOne('users', ['_id' => 1]);

        try {
            $this->mongo->insertOne('users', ['_id' => 1]);
        } catch (DuplicateKeyException) {
        }

        $failed = $this->events->events[1] ?? null;

        self::assertSame([CommandExecuted::class . ':insertOne', CommandFailed::class . ':insertOne'], $this->eventNames());
        self::assertInstanceOf(CommandFailed::class, $failed);
        self::assertInstanceOf(DuplicateKeyException::class, $failed->exception);
        self::assertGreaterThan(0.0, $failed->durationMs);
    }

    #[Test]
    public function aClientWithoutADispatcherWorksTheSame(): void
    {
        $mongo = new MongoDocumentClient($this->connection);

        self::assertSame(7, $mongo->insertOne('users', ['_id' => 7]));
        self::assertSame([], $this->events->events);
    }
}
