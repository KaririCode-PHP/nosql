<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Core\KeyValue;

use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
use KaririCode\NoSql\Core\Driver\KeyValue\PredisConnection;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
use PHPUnit\Framework\Attributes\CoversClass;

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
}
