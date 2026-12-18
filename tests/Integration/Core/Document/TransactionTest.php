<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Core\Document;

use DomainException;
use KaririCode\NoSql\Contract\Document\DocumentClient;
use KaririCode\NoSql\Core\Document\Failures;
use KaririCode\NoSql\Core\Document\MongoDocumentClient;
use KaririCode\NoSql\Enum\ReturnDocument;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\DocumentCommandFailedException;
use KaririCode\NoSql\Exception\DuplicateKeyException;
use KaririCode\NoSql\ValueObject\BulkOperation;
use KaririCode\NoSql\ValueObject\FindAndModifyOptions;
use KaririCode\NoSql\ValueObject\FindOptions;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(MongoDocumentClient::class)]
#[CoversClass(Failures::class)]
final class TransactionTest extends MongoDbTestCase
{
    #[Test]
    public function theWorkCommitsAsAWholeAndItsResultComesBack(): void
    {
        $outside = 0;

        $result = $this->mongo->transaction(function (DocumentClient $tx) use (&$outside): string {
            $tx->insertOne('orders', ['_id' => 1, 'total' => 10]);
            $tx->updateOne('stock', ['_id' => 'pen'], ['$inc' => ['units' => -1]], upsert: true);
            $outside = $this->mongo->countDocuments('orders');

            return (string) $tx->countDocuments('orders');
        });

        self::assertSame('1', $result);
        self::assertSame(0, $outside, 'a client outside the transaction does not see its writes before the commit');
        self::assertSame(1, $this->mongo->countDocuments('orders'));
        self::assertSame(['_id' => 'pen', 'units' => -1], $this->mongo->findOne('stock', ['_id' => 'pen']));
    }

    #[Test]
    public function everyOperationOfTheBoundClientRunsInTheTransaction(): void
    {
        $this->mongo->insertMany('users', [['_id' => 1, 'g' => 'a', 'n' => 1], ['_id' => 2, 'g' => 'a', 'n' => 2], ['_id' => 3, 'g' => 'b', 'n' => 3]]);
        $this->mongo->createCollection('audit');
        $before = iterator_to_array($this->mongo->find('users'), false);
        $seen = [];
        $runs = 0;

        $this->mongo->transaction(function (DocumentClient $tx) use (&$seen, &$runs, $before): void {
            if (++$runs > 1) {
                // An operation outside the session meets the transaction's
                // writes, and the library would retry the work for 120 s.
                throw new LogicException('The work ran again: an operation left the transaction.');
            }

            $tx->insertOne('users', ['_id' => 4, 'g' => 'b', 'n' => 4]);
            $tx->insertMany('audit', [['_id' => 'x'], ['_id' => 'y']]);
            $tx->updateOne('users', ['_id' => 1], ['$set' => ['n' => 10]]);
            $tx->updateMany('users', ['g' => 'b'], ['$inc' => ['n' => 100]]);
            $tx->replaceOne('users', ['_id' => 2], ['g' => 'a', 'n' => 20]);
            $tx->bulkWrite('audit', [BulkOperation::insertOne(['_id' => 'z'])]);
            $tx->deleteOne('audit', ['_id' => 'x']);
            $tx->deleteMany('audit', ['_id' => 'y']);
            $tx->createIndex('fresh', ['k' => 1]);

            $seen = [
                'findOne' => $tx->findOne('users', ['_id' => 4]),
                'find' => array_column(iterator_to_array($tx->find('users', [], new FindOptions(sort: ['_id' => 1])), false), 'n'),
                'count' => $tx->countDocuments('users', ['g' => 'b']),
                'distinct' => $tx->distinct('users', 'n', ['g' => 'b']),
                'aggregate' => iterator_to_array($tx->aggregate('audit', [['$sort' => ['_id' => 1]]]), false),
                'findOneAndUpdate' => $tx->findOneAndUpdate('users', ['_id' => 4], ['$set' => ['m' => 1]], new FindAndModifyOptions(returnDocument: ReturnDocument::After)),
                // The time limit ends a write outside the session, which would
                // wait for the transaction's own write to the same document.
                'findOneAndReplace' => $tx->findOneAndReplace('users', ['_id' => 3], ['g' => 'c'], new FindAndModifyOptions(returnDocument: ReturnDocument::After, maxTimeMs: 2000)),
                'findOneAndDelete' => $tx->findOneAndDelete('audit', ['_id' => 'z']),
                'runCommand' => $tx->runCommand(['find' => 'users', 'filter' => ['_id' => 4]]),
                'outside' => iterator_to_array($this->mongo->find('users'), false) === $before
                    && $this->mongo->countDocuments('audit') === 0
                    && $this->mongo->listIndexes('fresh') === [],
            ];
        });

        self::assertSame(['_id' => 4, 'g' => 'b', 'n' => 104], $seen['findOne']);
        self::assertSame([10, 20, 103, 104], $seen['find']);
        self::assertSame(2, $seen['count']);
        self::assertSame([103, 104], $seen['distinct']);
        self::assertSame([['_id' => 'z']], $seen['aggregate']);
        self::assertSame(['_id' => 4, 'g' => 'b', 'n' => 104, 'm' => 1], $seen['findOneAndUpdate']);
        self::assertSame(['_id' => 3, 'g' => 'c'], $seen['findOneAndReplace']);
        self::assertSame(['_id' => 'z'], $seen['findOneAndDelete']);
        self::assertSame([['_id' => 4, 'g' => 'b', 'n' => 104, 'm' => 1]], $seen['runCommand']);
        self::assertTrue($seen['outside'], 'nothing is visible outside before the commit');
        self::assertSame(4, $this->mongo->countDocuments('users'));
        self::assertSame(0, $this->mongo->countDocuments('audit'));
        self::assertSame(['_id_', 'k_1'], array_column($this->mongo->listIndexes('fresh'), 'name'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anOperationATransactionCannotRunFailsInsideIt(): void
    {
        $this->mongo->createCollection('users');

        foreach ([
            'estimatedDocumentCount' => static fn(DocumentClient $tx): mixed => $tx->estimatedDocumentCount('users'),
            'listCollectionNames' => static fn(DocumentClient $tx): mixed => $tx->listCollectionNames(),
            'dropCollection' => static function (DocumentClient $tx): void {
                $tx->dropCollection('users');
            },
        ] as $command => $work) {
            try {
                $this->mongo->transaction($work);
                self::fail($command . ' ran outside the transaction.');
            } catch (CommandFailedException $error) {
                self::assertSame($command, $error->command);
            }
        }

        self::assertSame(['users'], $this->mongo->listCollectionNames());
    }

    #[Test]
    #[Group('fail-closed')]
    public function theBoundClientRefusesWorkOnceTheTransactionHasEnded(): void
    {
        $committed = $this->mongo->transaction(static fn(DocumentClient $tx): DocumentClient => $tx);
        $aborted = null;

        try {
            $this->mongo->transaction(static function (DocumentClient $tx) use (&$aborted): never {
                $aborted = $tx;

                throw new DomainException('The work gave up.');
            });
        } catch (DomainException) {
            // The work's own exception; the session ends all the same.
        }

        foreach (['committed' => $committed, 'aborted' => $aborted] as $outcome => $kept) {
            self::assertInstanceOf(DocumentClient::class, $kept);

            try {
                $kept->insertOne('users', ['_id' => 1]);
                self::fail("The client of a transaction that {$outcome} ran outside it.");
            } catch (CommandFailedException $error) {
                self::assertSame('insertOne', $error->command);
                self::assertSame('[NS_6220] insertOne failed in the MongoDB driver.', $error->getMessage());
            }
        }

        self::assertNull($this->mongo->findOne('users', ['_id' => 1]));
    }

    #[Test]
    public function aDriverExceptionThatEscapesTheWorkIsMappedLikeAnyOther(): void
    {
        $users = $this->connection->database()->getCollection('users');
        $users->insertOne(['_id' => 1]);

        try {
            $this->mongo->transaction(static function () use ($users): void {
                $users->insertOne(['_id' => 1]);
            });
            self::fail('The duplicate was accepted.');
        } catch (DuplicateKeyException $error) {
            self::assertSame('transaction', $error->command);
        }
    }

    #[Test]
    public function aNullResultComesBackAsNull(): void
    {
        self::assertNull($this->mongo->transaction(static function (DocumentClient $tx): mixed {
            $tx->insertOne('orders', ['_id' => 1]);

            return null;
        }));
        self::assertSame(1, $this->mongo->countDocuments('orders'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anExceptionOfTheWorkAbortsAndReachesTheCallerUnchanged(): void
    {
        $thrown = new DomainException('out of stock');

        try {
            $this->mongo->transaction(static function (DocumentClient $tx) use ($thrown): never {
                $tx->insertOne('orders', ['_id' => 1]);

                throw $thrown;
            });
        } catch (DomainException $error) {
            self::assertSame($thrown, $error);
        }

        self::assertSame(0, $this->mongo->countDocuments('orders'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFailureOfTheDatabaseAbortsTheWholeTransaction(): void
    {
        $this->mongo->insertOne('users', ['_id' => 1]);

        try {
            $this->mongo->transaction(static function (DocumentClient $tx): void {
                $tx->insertOne('users', ['_id' => 2]);
                $tx->insertOne('users', ['_id' => 1]);
            });
            self::fail('The duplicate was committed.');
        } catch (DuplicateKeyException $error) {
            self::assertSame('insertOne', $error->command);
        }

        self::assertSame(1, $this->mongo->countDocuments('users'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function transactionsDoNotNest(): void
    {
        $this->expectException(ArgumentException::class);
        $this->expectExceptionMessage('[NS_6226] transaction: transactions do not nest: this client already runs in one.');

        $this->mongo->transaction(static fn(DocumentClient $tx): mixed => $tx->transaction(static fn(): int => 1));
    }

    #[Test]
    public function aTransientErrorRunsTheWholeWorkAgain(): void
    {
        $this->mongo->createCollection('orders');
        $this->failPoint(['mode' => ['times' => 1], 'data' => ['failCommands' => ['insert'], 'errorCode' => 112, 'errorLabels' => ['TransientTransactionError']]]);
        $runs = 0;

        $this->mongo->transaction(static function (DocumentClient $tx) use (&$runs): void {
            ++$runs;
            $tx->insertOne('orders', ['_id' => $runs]);
        });

        self::assertSame(2, $runs);
        self::assertSame([['_id' => 2]], iterator_to_array($this->mongo->find('orders'), false));
    }

    #[Test]
    public function aCommitWithAnUnknownResultIsRetried(): void
    {
        $this->mongo->createCollection('orders');
        $this->failPoint(['mode' => ['times' => 1], 'data' => ['failCommands' => ['commitTransaction'], 'errorCode' => 64, 'errorLabels' => ['UnknownTransactionCommitResult']]]);

        $this->mongo->transaction(static function (DocumentClient $tx): void {
            $tx->insertOne('orders', ['_id' => 1]);
        });

        self::assertSame(1, $this->mongo->countDocuments('orders'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCommitTheServerRefusesIsACodedFailure(): void
    {
        $this->mongo->createCollection('orders');
        $this->failPoint(['mode' => ['times' => 1], 'data' => ['failCommands' => ['commitTransaction'], 'errorCode' => 2]]);

        try {
            $this->mongo->transaction(static function (DocumentClient $tx): void {
                $tx->insertOne('orders', ['_id' => 1]);
            });
            self::fail('The commit was accepted.');
        } catch (DocumentCommandFailedException $error) {
            self::assertSame('[NS_6220] transaction failed: the server answered with error 2 (BadValue).', $error->getMessage());
            self::assertSame(2, $error->serverCode);
        }

        self::assertSame(0, $this->mongo->countDocuments('orders'));
    }
}
