<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Core\KeyValue;

use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
use KaririCode\NoSql\Core\Driver\KeyValue\PhpRedisConnection;
use KaririCode\NoSql\Core\KeyValue\Command;
use KaririCode\NoSql\Core\KeyValue\Key;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;

/**
 * The Key-Value suite through phpredis, which pools its persistent sockets
 * by host and port alone (`redis.pconnect.pooling_enabled`, its default).
 */
#[CoversClass(PhpRedisConnection::class)]
#[RequiresPhpExtension('redis')]
final class PhpRedisTest extends RedisTestCase
{
    #[\Override]
    protected static function connection(KeyValueConnectionParams $params): RedisConnection
    {
        return new PhpRedisConnection($params);
    }

    #[Test]
    public function aPersistentConnectionForgetsTheKeysTheOneBeforeWatched(): void
    {
        $this->client(self::params(persistent: true))->watch('stock');
        $this->observer()->set('stock', '0');

        self::assertSame([true], $this->client(self::params(persistent: true))->transaction(new Command('SET', [new Key('order'), 'mine'])));
    }
}
