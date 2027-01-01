<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Core\Driver;

use KaririCode\NoSql\Core\Driver\KeyValue\PredisConnection;
use KaririCode\NoSql\Enum\ReplyShape;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Exception\UnexpectedKeyValueReplyException;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
use KaririCode\NoSql\ValueObject\SentinelConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Predis\ClientInterface;
use Predis\Command\CommandInterface;
use Predis\Connection\ConnectionException as PredisConnectionException;
use Predis\Connection\NodeConnectionInterface;
use Predis\Connection\Resource\Exception\StreamInitException;
use Predis\Response\Error;
use Predis\Response\ServerException;
use Predis\Response\Status;
use stdClass;

#[CoversClass(PredisConnection::class)]
final class PredisConnectionTest extends TestCase
{
    /** @var list<array<string, mixed>> the parameters of every client the connection made */
    private array $parameters = [];

    /** @var list<ClientInterface> */
    private array $queue = [];

    // ── Opening ──────────────────────────────────────────────────────────

    #[Test]
    public function opensAClientWithTheParametersAndConnectsIt(): void
    {
        $client = $this->client();
        $client->expects(self::once())->method('connect');

        $params = new KeyValueConnectionParams(host: 'cache.internal', port: 6380, database: 2, username: 'app', password: 's3cret', timeout: 1.5, readTimeout: 4.0);
        $this->connection($params, $client)->connect();

        self::assertSame([[
            'scheme' => 'tcp',
            'host' => 'cache.internal',
            'port' => 6380,
            'database' => 2,
            'username' => 'app',
            'password' => 's3cret',
            'timeout' => 1.5,
            'read_write_timeout' => 4.0,
            'persistent' => false,
        ]], $this->parameters);
    }

    #[Test]
    public function noPasswordIsSentWhenNoneIsSet(): void
    {
        $this->connection(new KeyValueConnectionParams(), $this->client())->connect();

        self::assertNull($this->parameters[0]['password']);
        self::assertNull($this->parameters[0]['username']);
    }

    #[Test]
    public function aPersistentConnectionIsSharedOnlyByTheSameDatabaseAndUser(): void
    {
        $this->connection(new KeyValueConnectionParams(database: 4, username: 'app', password: 'x', persistent: true), $this->client())->connect();
        $this->connection(new KeyValueConnectionParams(persistent: true), $this->client())->connect();

        self::assertSame('kariricode-nosql:4:app', $this->parameters[0]['persistent']);
        self::assertSame('kariricode-nosql:0:', $this->parameters[1]['persistent']);
    }

    #[Test]
    public function aPersistentSocketThatAnswersInStepIsKept(): void
    {
        $client = $this->client();
        $client->expects(self::once())->method('connect');
        $client->expects(self::never())->method('disconnect');
        $client->expects(self::once())->method('executeCommand')
            ->with(self::callback(static fn(CommandInterface $command): bool => $command->getId() === 'ECHO'))
            ->willReturnCallback(static fn(CommandInterface $command): mixed => $command->getArgument(0));

        $this->connection(new KeyValueConnectionParams(persistent: true), $client)->connect();
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('answersOutOfStep')]
    public function aPersistentSocketOutOfStepIsReplaced(mixed $answer): void
    {
        $steps = [];
        $client = $this->client();
        $client->method('connect')->willReturnCallback(static function () use (&$steps): void {
            $steps[] = 'connect';
        });
        $client->method('disconnect')->willReturnCallback(static function () use (&$steps): void {
            $steps[] = 'disconnect';
        });
        $client->method('executeCommand')->willReturnCallback(static fn(): mixed => $answer instanceof \Exception ? throw $answer : $answer);

        $this->connection(new KeyValueConnectionParams(persistent: true), $client)->connect();

        self::assertSame(['connect', 'disconnect', 'connect'], $steps);
    }

    /** @return iterable<string, array{mixed}> */
    public static function answersOutOfStep(): iterable
    {
        yield 'a transaction left open' => [new Status('QUEUED')];
        yield 'the reply to another command' => ['the session of somebody else'];
        yield 'no value' => [null];
        yield 'an error reply' => [new ServerException('NOPERM this user has no permissions to run the echo command')];
        yield 'no answer in time' => [new PredisConnectionException(self::createStub(NodeConnectionInterface::class), 'Error while reading line from the server.')];
    }

    #[Test]
    public function aSocketOfItsOwnIsNotChecked(): void
    {
        $client = $this->client();
        $client->expects(self::once())->method('connect');
        $client->expects(self::never())->method('executeCommand');

        $this->connection(new KeyValueConnectionParams(), $client)->connect();
    }

    #[Test]
    #[Group('fail-closed')]
    public function aConnectionThatCannotOpenFailsWithTheEndpoint(): void
    {
        $refused = new StreamInitException('Connection refused [tcp://127.0.0.1:6379]');
        $client = $this->client();
        $client->method('connect')->willThrowException($refused);

        try {
            $this->connection(new KeyValueConnectionParams(password: 'wrong'), $client)->connect();
            self::fail('The connection opened.');
        } catch (ConnectionException $error) {
            self::assertSame('[NS_6200] Could not connect to the key-value store at "127.0.0.1:6379" through Predis.', $error->getMessage());
            self::assertSame($refused, $error->getPrevious());
        }
    }

    #[Test]
    public function anOpenClientIsKeptAndAClosedOneReplaced(): void
    {
        $open = $this->client(connected: true);
        $connection = $this->connection(new KeyValueConnectionParams(), $open);

        $connection->connect();
        $connection->connect();
        self::assertTrue($connection->isConnected());
        self::assertSame([], $this->queue);

        $closed = $this->client(connected: false);
        $replacement = $this->client(connected: true);
        $other = $this->connection(new KeyValueConnectionParams(), $closed, $replacement);

        $other->connect();
        self::assertFalse($other->isConnected());
        $other->connect();
        self::assertTrue($other->isConnected());
        self::assertSame([], $this->queue);
    }

    #[Test]
    public function nothingIsOpenBeforeTheFirstUse(): void
    {
        self::assertFalse($this->connection(new KeyValueConnectionParams())->isConnected());
        self::assertSame([], $this->parameters);
    }

    // ── Commands ─────────────────────────────────────────────────────────

    #[Test]
    public function sendsARawCommandAsGiven(): void
    {
        $client = $this->client(connected: true);
        $client->expects(self::once())->method('executeCommand')->with(self::callback(
            static fn(CommandInterface $command): bool => $command->getId() === 'SET' && $command->getArguments() === ['p:a', 'v', 'EX', '60'],
        ))->willReturn(new Status('OK'));

        self::assertTrue($this->connection(new KeyValueConnectionParams(), $client)->execute('SET', ['p:a', 'v', 'EX', '60']));
    }

    #[Test]
    public function repliesKeepTheirShapeAndStatusesBecomeTrue(): void
    {
        $client = $this->client(connected: true);
        $client->method('executeCommand')->willReturnOnConsecutiveCalls(null, 3, 'v', '', [new Status('QUEUED'), null, ['a', 1]], [2 => 'x', 5 => 'y'], 'string');
        $connection = $this->connection(new KeyValueConnectionParams(), $client);

        self::assertNull($connection->execute('GET', ['a']));
        self::assertSame(3, $connection->execute('DEL', ['a']));
        self::assertSame('v', $connection->execute('GET', ['a']));
        self::assertSame('', $connection->execute('GET', ['e']));
        self::assertSame([true, null, ['a', 1]], $connection->execute('EXEC', []));
        self::assertSame(['x', 'y'], $connection->execute('X', []));
        self::assertSame('string', $connection->execute('TYPE', ['a']));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anErrorReplyThrows(): void
    {
        $client = $this->client(connected: true);
        $client->method('executeCommand')->willThrowException(new ServerException('WRONGTYPE Operation against a key holding the wrong kind of value'));

        try {
            $this->connection(new KeyValueConnectionParams(), $client)->execute('INCR', ['a']);
            self::fail('The error was swallowed.');
        } catch (CommandFailedException $error) {
            self::assertSame('INCR', $error->command);
            self::assertSame('WRONGTYPE Operation against a key holding the wrong kind of value', $error->reply);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function anErrorInsideExecThrows(): void
    {
        $client = $this->client(connected: true);
        $client->method('executeCommand')->willReturn([new Status('OK'), new Error('ERR value is not an integer or out of range')]);

        try {
            $this->connection(new KeyValueConnectionParams(), $client)->execute('EXEC', []);
            self::fail('The error inside EXEC was swallowed.');
        } catch (CommandFailedException $error) {
            self::assertSame(['EXEC', 'ERR value is not an integer or out of range'], [$error->command, $error->reply]);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aReplyThatIsNoRedisReplyIsReported(): void
    {
        $client = $this->client(connected: true);
        $client->method('executeCommand')->willReturnOnConsecutiveCalls(1.5, [new stdClass()]);
        $connection = $this->connection(new KeyValueConnectionParams(), $client);

        foreach (['a float' => 1.5, 'an object in a list' => new stdClass()] as $case => $reply) {
            try {
                $connection->execute('X', []);
                self::fail('Accepted ' . $case);
            } catch (UnexpectedReplyException $error) {
                self::assertSame(UnexpectedKeyValueReplyException::forCommand(command: 'X', expected: ReplyShape::RedisReply, reply: $reply)->getMessage(), $error->getMessage());
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aBrokenConnectionIsLostAndOpenedAgainOnTheNextCommand(): void
    {
        $broken = new PredisConnectionException(self::createStub(NodeConnectionInterface::class), 'Stream is already at the end');
        $first = $this->client(connected: true);
        $first->method('executeCommand')->willThrowException($broken);
        $second = $this->client(connected: true);
        $second->method('executeCommand')->willReturn('v');
        $connection = $this->connection(new KeyValueConnectionParams(), $first, $second);

        try {
            $connection->execute('GET', ['a']);
            self::fail('The broken connection was hidden.');
        } catch (ConnectionException $error) {
            self::assertSame(NoSqlCode::ConnectionLost, $error->errorCode);
            self::assertSame($broken, $error->getPrevious());
            self::assertSame('[NS_6201] The connection through Predis broke while GET ran; the store may or may not have run it.', $error->getMessage());
        }

        self::assertSame('v', $connection->execute('GET', ['a']));
        self::assertSame([], $this->queue);
    }

    #[Test]
    public function pingIsTrueForAStatusAndFalseOnAnyFailure(): void
    {
        $client = $this->client(connected: true);
        $replies = [new Status('PONG'), 'PONG', new ServerException('NOAUTH Authentication required.')];
        $client->method('executeCommand')->willReturnCallback(static function () use (&$replies): mixed {
            $reply = array_shift($replies);

            return $reply instanceof \Throwable ? throw $reply : $reply;
        });
        $connection = $this->connection(new KeyValueConnectionParams(), $client);

        self::assertTrue($connection->ping());
        self::assertFalse($connection->ping());
        self::assertFalse($connection->ping());
    }

    #[Test]
    public function pingIsFalseWhenTheStoreCannotBeReached(): void
    {
        $client = $this->client();
        $client->method('connect')->willThrowException(new StreamInitException('Connection refused'));

        self::assertFalse($this->connection(new KeyValueConnectionParams(), $client)->ping());
    }

    // ── Closing ──────────────────────────────────────────────────────────

    #[Test]
    public function disconnectClosesTheClientAndForgetsIt(): void
    {
        $client = $this->client(connected: true);
        $client->expects(self::once())->method('disconnect');
        $connection = $this->connection(new KeyValueConnectionParams(), $client);

        $connection->connect();
        $connection->disconnect();
        $connection->disconnect();

        self::assertFalse($connection->isConnected());
    }

    // ── Sentinel ─────────────────────────────────────────────────────────

    #[Test]
    public function asksEachSentinelInTurnAndConnectsToTheMaster(): void
    {
        $down = $this->client();
        $down->method('executeCommand')->willThrowException(new StreamInitException('Connection refused'));
        $down->expects(self::once())->method('disconnect');
        $up = $this->client();
        $up->expects(self::once())->method('executeCommand')->with(self::callback(
            static fn(CommandInterface $command): bool => $command->getId() === 'SENTINEL' && $command->getArguments() === ['get-master-addr-by-name', 'mymaster'],
        ))->willReturn(['10.0.0.9', '6390']);
        $up->expects(self::once())->method('disconnect');
        $master = $this->client();
        $master->expects(self::once())->method('connect');

        $sentinel = new SentinelConfig(['10.0.0.1:26379', '[::1]:26380'], 'mymaster', 'sentinel-user', 'sentinel-pw');
        $this->connection(new KeyValueConnectionParams(database: 1, password: 'master-pw', timeout: 1.0, readTimeout: 3.0, sentinel: $sentinel), $down, $up, $master)->connect();

        self::assertSame([], $this->queue);
        self::assertSame(
            ['scheme' => 'tcp', 'host' => '10.0.0.1', 'port' => 26379, 'username' => 'sentinel-user', 'password' => 'sentinel-pw', 'timeout' => 1.0, 'read_write_timeout' => 3.0],
            $this->parameters[0],
        );
        self::assertSame('::1', $this->parameters[1]['host']);
        self::assertSame(26380, $this->parameters[1]['port']);
        self::assertSame(['10.0.0.9', 6390, 1, 'master-pw'], [$this->parameters[2]['host'], $this->parameters[2]['port'], $this->parameters[2]['database'], $this->parameters[2]['password']]);
    }

    #[Test]
    public function aSentinelWithoutPasswordIsAskedWithoutOne(): void
    {
        $sentinel = $this->client();
        $sentinel->method('executeCommand')->willReturn(['10.0.0.9', '6390']);

        $this->connection(new KeyValueConnectionParams(sentinel: new SentinelConfig(['s1:26379'], 'mymaster')), $sentinel, $this->client())->connect();

        self::assertNull($this->parameters[0]['password']);
        self::assertNull($this->parameters[0]['username']);
    }

    #[Test]
    public function sentinelsThatCannotAnswerAreSkipped(): void
    {
        $unknowing = $this->client();
        $unknowing->method('executeCommand')->willReturn(null);
        $garbled = $this->client();
        $garbled->method('executeCommand')->willReturn(['10.0.0.9']);
        $answering = $this->client();
        $answering->method('executeCommand')->willReturn(['10.0.0.9', '6390']);

        $this->connection(new KeyValueConnectionParams(sentinel: new SentinelConfig(['s1:1', 's2:2', 's3:3'], 'mymaster')), $unknowing, $garbled, $answering, $this->client())->connect();

        self::assertSame([], $this->queue);
    }

    #[Test]
    #[Group('fail-closed')]
    public function noMasterIsReportedWithTheLastSentinelFailure(): void
    {
        $refused = new StreamInitException('Connection refused');
        $first = $this->client();
        $first->method('executeCommand')->willThrowException($refused);
        $second = $this->client();
        $second->method('executeCommand')->willReturn(['10.0.0.9', 'not-a-port']);

        try {
            $this->connection(new KeyValueConnectionParams(sentinel: new SentinelConfig(['s1:1', 's2:2'], 'mymaster')), $first, $second)->connect();
            self::fail('A master was made up.');
        } catch (ConnectionException $error) {
            self::assertSame(NoSqlCode::MasterNotResolved, $error->errorCode);
            self::assertSame($refused, $error->getPrevious());
        }
    }

    // ── Doubles ──────────────────────────────────────────────────────────

    private function connection(KeyValueConnectionParams $params, ClientInterface ...$clients): PredisConnection
    {
        $this->queue = array_values($clients);

        return new PredisConnection($params, function (array $parameters): ClientInterface {
            $this->parameters[] = $parameters;

            return array_shift($this->queue) ?? throw new \LogicException('No more Predis doubles.');
        });
    }

    /** @return ClientInterface&MockObject */
    private function client(?bool $connected = null): ClientInterface
    {
        $client = $this->createMock(ClientInterface::class);

        if ($connected !== null) {
            $node = self::createStub(NodeConnectionInterface::class);
            $node->method('isConnected')->willReturn($connected);
            $client->method('getConnection')->willReturn($node);
        }

        return $client;
    }

    /** Predis 3.0.0 and 3.0.1 throw it on the first use of a socket that is gone; it reached the application, also from ping(). */
    #[Test]
    #[Group('fail-closed')]
    public function aPlainRuntimeExceptionOfPredisIsALostConnectionToo(): void
    {
        $gone = new \RuntimeException('Unable to read from stream', 1);
        $first = $this->client(connected: true);
        $first->method('executeCommand')->willThrowException($gone);
        $second = $this->client(connected: true);
        $second->method('executeCommand')->willThrowException($gone);
        $third = $this->client(connected: true);
        $third->method('executeCommand')->willReturn('v');
        $connection = $this->connection(new KeyValueConnectionParams(), $first, $second, $third);

        try {
            $connection->execute('GET', ['a']);
            self::fail('The exception of Predis was not translated.');
        } catch (ConnectionException $error) {
            self::assertSame([NoSqlCode::ConnectionLost, $gone], [$error->errorCode, $error->getPrevious()]);
        }

        self::assertFalse($connection->ping());
        self::assertSame('v', $connection->execute('GET', ['a']));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSocketThatIsGoneWhileItOpensIsAFailedConnection(): void
    {
        $gone = new \RuntimeException('Unable to write to stream', 1);
        $stale = $this->client();
        $stale->method('executeCommand')->willThrowException($gone); // the ECHO
        $stale->expects(self::exactly(2))->method('connect')->willReturnOnConsecutiveCalls(null, self::throwException($gone));

        try {
            $this->connection(new KeyValueConnectionParams(persistent: true), $stale)->connect();
            self::fail('The exception of Predis was not translated.');
        } catch (ConnectionException $error) {
            self::assertSame([NoSqlCode::ConnectionFailed, $gone], [$error->errorCode, $error->getPrevious()]);
        }
    }

    #[Test]
    public function aSentinelWhoseSocketIsGoneIsSkipped(): void
    {
        $gone = $this->client();
        $gone->method('executeCommand')->willThrowException(new \RuntimeException('Unable to read from stream', 1));
        $answers = $this->client();
        $answers->method('executeCommand')->willReturn(['10.0.0.9', '6390']);

        $this->connection(new KeyValueConnectionParams(sentinel: new SentinelConfig(['s1:1', 's2:2'], 'mymaster')), $gone, $answers, $this->client())->connect();

        self::assertSame(['s1', 's2', '10.0.0.9'], array_column($this->parameters, 'host'));
    }
}
