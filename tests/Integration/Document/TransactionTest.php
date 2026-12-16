<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Document;

use DomainException;
use KaririCode\NoSql\Contract\Document\DocumentClient;
use KaririCode\NoSql\Document\Failures;
use KaririCode\NoSql\Document\MongoDocumentClient;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\DuplicateKeyException;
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
        } catch (CommandFailedException $error) {
            self::assertSame('[NS_6220] transaction failed: the server answered with error 2 (BadValue).', $error->getMessage());
            self::assertSame(2, $error->serverCode);
        }

        self::assertSame(0, $this->mongo->countDocuments('orders'));
    }
}
