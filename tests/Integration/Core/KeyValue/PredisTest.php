<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Core\KeyValue;

use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
use KaririCode\NoSql\Core\Driver\KeyValue\PredisConnection;
use KaririCode\NoSql\Core\KeyValue\Command;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Predis\Client;
use Predis\Command\RawCommand;

/**
 * The Key-Value suite through Predis, which keeps one persistent socket per
 * id, and so per database and user.
 */
#[CoversClass(PredisConnection::class)]
final class PredisTest extends RedisTestCase
{
    #[\Override]
    protected static function connection(KeyValueConnectionParams $params): RedisConnection
    {
        return new PredisConnection($params);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aReplyThatAKilledRequestLeftUnreadNeverReachesTheNextOne(): void
    {
        $id = new Command('CLIENT', ['ID']);
        $this->observer()->set('session', 'mine');
        $killed = null;
        $connection = new PredisConnection(self::params(persistent: true), static function (array $parameters) use (&$killed): Client {
            return $killed = new Client($parameters);
        });
        $left = $connection->execute('CLIENT', ['ID']);
        self::assertIsInt($left);
        self::assertInstanceOf(Client::class, $killed);
        $killed->getConnection()->writeRequest(new RawCommand('ECHO', ['the session of somebody else'])); // and no read

        $next = $this->client(self::params(persistent: true));

        self::assertSame('mine', $next->get('session'));
        self::assertNotSame($left, $next->execute($id), 'the socket is another');
        self::assertSame('', $this->observer()->execute(new Command('CLIENT', ['LIST', 'ID', $left])), 'the one before is closed');
    }
}
