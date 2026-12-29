<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Core\Document;

use KaririCode\NoSql\Core\Connection\ConnectionRegistry;
use KaririCode\NoSql\Core\Document\Failures;
use KaririCode\NoSql\Core\Document\MongoDocumentClient;
use KaririCode\NoSql\Core\Driver\Document\MongoDbConnection;
use KaririCode\NoSql\Core\Driver\KeyValue\PredisConnection;
use KaririCode\NoSql\Exception\ConfigurationException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\ValueObject\DocumentConnectionParams;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
use MongoDB\Driver\Exception\AuthenticationException;
use MongoDB\Driver\Exception\ConnectionTimeoutException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(MongoDbConnection::class)]
#[CoversClass(ConnectionRegistry::class)]
#[CoversClass(Failures::class)]
final class MongoDbConnectionTest extends MongoDbTestCase
{
    #[Test]
    public function theConnectionOpensOnFirstUseAndClosesOnDisconnect(): void
    {
        $connection = new MongoDbConnection(self::params());

        self::assertFalse($connection->isConnected());
        self::assertSame(self::DATABASE, $connection->databaseName());
        self::assertSame(self::DATABASE, $connection->database()->getDatabaseName());
        self::assertTrue($connection->isConnected());
        self::assertSame($connection->database()->getManager(), $connection->database()->getManager(), 'the client is opened once');

        $connection->disconnect();

        self::assertFalse($connection->isConnected());
        self::assertTrue($connection->ping());
        self::assertTrue($connection->isConnected());

        $connection->connect();
        $session = $connection->startSession();

        self::assertFalse($session->isInTransaction());
        self::assertSame(['root' => 'array', 'document' => 'array', 'array' => 'array'], $connection->database()->getTypeMap());
        self::assertSame('majority', $connection->database()->getWriteConcern()->getW());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aServerThatDoesNotAnswerFailsWithTheEndpointAndNoSecret(): void
    {
        $params = new DocumentConnectionParams(database: 'shop', hosts: ['127.0.0.1:1'], username: 'shop', password: 's3cr3t', serverSelectionTimeout: 0.2);
        $connection = new MongoDbConnection($params);

        try {
            $connection->connect();
            self::fail('The connection opened.');
        } catch (ConnectionException $error) {
            self::assertSame('[NS_6200] Could not connect to MongoDB at "mongodb://127.0.0.1:1/" through mongodb/mongodb.', $error->getMessage());
            self::assertInstanceOf(ConnectionTimeoutException::class, $error->getPrevious());
            self::assertStringNotContainsString('s3cr3t', $error->getMessage());
        }

        self::assertFalse($connection->isConnected());
        self::assertFalse($connection->ping());

        try {
            (new MongoDocumentClient($connection))->insertOne('users', ['_id' => 1]);
            self::fail('The write reached a server.');
        } catch (ConnectionException $error) {
            self::assertSame('[NS_6200] insertOne could not reach MongoDB: no server was selected in time, or the credentials or TLS were refused.', $error->getMessage());
        }

        $this->expectExceptionMessage('[NS_6200] Could not connect to MongoDB at "mongodb://127.0.0.1:1/" through mongodb/mongodb.');
        $connection->startSession();
    }

    #[Test]
    #[Group('fail-closed')]
    public function refusedCredentialsFailAsAConnectionThatCannotOpen(): void
    {
        $params = new DocumentConnectionParams(
            database: self::DATABASE,
            hosts: (array) explode(',', (string) getenv('NOSQL_MONGODB_HOSTS')),
            username: 'nobody',
            password: 'wrong',
            serverSelectionTimeout: 2.0,
            directConnection: true,
        );

        try {
            (new MongoDbConnection($params))->connect();
            self::fail('The credentials were accepted.');
        } catch (ConnectionException $error) {
            self::assertSame(NoSqlCode::ConnectionFailed, $error->errorCode);
            self::assertInstanceOf(AuthenticationException::class, $error->getPrevious());
        }

        try {
            (new MongoDocumentClient(new MongoDbConnection($params)))->countDocuments('users');
            self::fail('The credentials were accepted.');
        } catch (ConnectionException $error) {
            self::assertSame('[NS_6200] countDocuments could not reach MongoDB: no server was selected in time, or the credentials or TLS were refused.', $error->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSocketThatBreaksWhileAnOperationRunsIsAConnectionLost(): void
    {
        $this->mongo->insertOne('users', ['_id' => 1]);
        $this->failPoint(['mode' => ['times' => 2], 'data' => ['failCommands' => ['find'], 'closeConnection' => true]]);

        try {
            $this->mongo->findOne('users', ['_id' => 1]);
            self::fail('The socket did not break.');
        } catch (ConnectionException $error) {
            self::assertSame('[NS_6201] The connection to MongoDB broke while findOne ran; the server may or may not have run it.', $error->getMessage());
        }

        // The first command after the server closed the socket may still
        // meet it; the one after opens a new socket.
        $this->connection->ping();
        self::assertSame(['_id' => 1], $this->mongo->findOne('users', ['_id' => 1]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aConnectionStringTheDriverRefusesIsAConfigurationError(): void
    {
        // Every version of the driver refuses a name with an empty first part, without asking a name server.
        $connection = new MongoDbConnection(new DocumentConnectionParams(database: 'shop', hosts: ['.cluster.example.com'], srv: true));

        try {
            $connection->database();
            self::fail('The connection string was accepted.');
        } catch (ConfigurationException $error) {
            self::assertSame(NoSqlCode::InvalidOption, $error->errorCode);
            self::assertSame('[NS_6370] The option "hosts" must form a connection string the driver accepts; the previous exception says why.', $error->getMessage());
            $driver = $error->getPrevious();
            self::assertNotNull($driver);
            self::assertStringStartsWith('Failed to parse MongoDB URI', $driver->getMessage());
        }

        self::assertFalse($connection->isConnected());
    }

    #[Test]
    public function theRegistryHandsOutADocumentConnectionByName(): void
    {
        $registry = new ConnectionRegistry([
            'catalog' => $this->connection,
            'cache' => new PredisConnection(new KeyValueConnectionParams()),
        ]);

        self::assertSame($this->connection, $registry->document('catalog'));
        self::assertTrue($registry->healthCheck()['catalog']);

        try {
            $registry->document('cache');
            self::fail('A key-value connection was handed out as a document one.');
        } catch (ConfigurationException $error) {
            self::assertSame('[NS_6373] The connection "cache" is ' . PredisConnection::class . ', not a document connection.', $error->getMessage());
        }

        $this->expectExceptionMessage('is ' . MongoDbConnection::class . ', not a key-value connection.');
        $registry->keyValue('catalog');
    }
}
