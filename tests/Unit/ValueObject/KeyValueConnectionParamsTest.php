<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\ValueObject;

use Closure;
use KaririCode\NoSql\Exception\ConfigurationException;
use KaririCode\NoSql\Exception\InvalidOptionException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Tests\Support\Trace;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
use KaririCode\NoSql\ValueObject\SentinelConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(KeyValueConnectionParams::class)]
#[CoversClass(SentinelConfig::class)]
final class KeyValueConnectionParamsTest extends TestCase
{
    #[Test]
    public function theDefaultsReachALocalRedis(): void
    {
        $params = new KeyValueConnectionParams();

        self::assertSame(['127.0.0.1', 6379, 0, null, '', 2.0, 2.0, false, null, ''], [
            $params->host, $params->port, $params->database, $params->username, $params->password,
            $params->timeout, $params->readTimeout, $params->persistent, $params->sentinel, $params->name,
        ]);
        self::assertSame('127.0.0.1:6379', $params->endpoint());
    }

    #[Test]
    public function theLimitsOfEachOptionAreAccepted(): void
    {
        $low = new KeyValueConnectionParams(host: 'h', port: 1, database: 0, username: 'u', password: 'p', timeout: 0.001, readTimeout: 0.001);
        $high = new KeyValueConnectionParams(host: str_repeat('h', 255), port: 65535, database: 1_000_000, name: str_repeat('n', 64));

        self::assertSame([1, 65535, 1_000_000], [$low->port, $high->port, $high->database]);
        self::assertSame('u', $low->username);
    }

    /** @param Closure(): KeyValueConnectionParams $build */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('outOfRange')]
    public function aValueOutOfRangeFailsWhenTheParametersAreBuilt(Closure $build, string $message): void
    {
        try {
            $build();
            self::fail('The value was accepted.');
        } catch (ConfigurationException $error) {
            self::assertSame(NoSqlCode::InvalidOption, $error->errorCode);
            self::assertSame('[NS_6370] ' . $message, $error->getMessage());
        }
    }

    /** @return iterable<string, array{Closure(): KeyValueConnectionParams, string}> */
    public static function outOfRange(): iterable
    {
        $host = 'The option "host" must be 1 to 255 characters, with no spaces or control characters.';

        yield 'an empty host' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(host: ''), $host];
        yield 'a host with a space' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(host: 'redis internal'), $host];
        yield 'a host with a newline' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(host: "redis\n"), $host];
        yield 'a host of 256 characters' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(host: str_repeat('h', 256)), $host];
        yield 'port 0' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(port: 0), 'The option "port" must be between 1 and 65535.'];
        yield 'port 65536' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(port: 65536), 'The option "port" must be between 1 and 65535.'];
        yield 'a negative database' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(database: -1), 'The option "database" must not be negative.'];
        yield 'an empty username' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(username: ''), 'The option "username" must not be empty or hold spaces or control characters.'];
        yield 'a username with a space' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(username: 'app user'), 'The option "username" must not be empty or hold spaces or control characters.'];
        yield 'a username without a password' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(username: 'app'), 'The option "username" needs a password: without one the connection would work as the default user. A user that Redis holds as nopass takes any.'];
        yield 'a name with a colon' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(name: 'a:b'), 'The option "name" must be at most 64 letters, digits, ".", "_" or "-".'];
        yield 'a name with a newline' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(name: "a\n"), 'The option "name" must be at most 64 letters, digits, ".", "_" or "-".'];
        yield 'a name of 65 characters' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(name: str_repeat('n', 65)), 'The option "name" must be at most 64 letters, digits, ".", "_" or "-".'];
        yield 'no timeout' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(timeout: 0.0), 'The option "timeout" must be a number of seconds above zero.'];
        yield 'an infinite timeout' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(timeout: INF), 'The option "timeout" must be a number of seconds above zero.'];
        yield 'a negative read timeout' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(readTimeout: -1.0), 'The option "readTimeout" must be a number of seconds above zero.'];
        yield 'a read timeout of NaN' => [static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(readTimeout: NAN), 'The option "readTimeout" must be a number of seconds above zero.'];
    }

    #[Test]
    public function theMastersAddressKeepsEverythingElseAndDropsTheSentinel(): void
    {
        $params = new KeyValueConnectionParams(
            database: 3,
            username: 'app',
            password: 's3cret',
            timeout: 1.0,
            readTimeout: 9.0,
            persistent: true,
            sentinel: new SentinelConfig(['s1:26379'], 'mymaster'),
            name: 'cache',
        );

        $master = $params->atAddress('10.0.0.9', 6390);

        self::assertSame('sentinel:mymaster', $params->endpoint());
        self::assertSame('10.0.0.9:6390', $master->endpoint());
        self::assertSame([3, 'app', 's3cret', 1.0, 9.0, true, null, 'cache'], [
            $master->database, $master->username, $master->password, $master->timeout, $master->readTimeout, $master->persistent, $master->sentinel, $master->name,
        ]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function thePasswordsStayOutOfDumps(): void
    {
        $params = new KeyValueConnectionParams(password: 'master-pw', sentinel: new SentinelConfig(['s1:26379'], 'mymaster', 'u', 'sentinel-pw'));

        $dump = print_r($params, true);

        self::assertStringNotContainsString('master-pw', $dump);
        self::assertStringNotContainsString('sentinel-pw', $dump);
        self::assertStringContainsString('********', $dump);
        self::assertSame('', (new KeyValueConnectionParams())->__debugInfo()['password']);
        self::assertSame(
            ['host', 'port', 'database', 'username', 'password', 'timeout', 'readTimeout', 'persistent', 'sentinel', 'name'],
            array_keys($params->__debugInfo()),
        );
        self::assertSame(['sentinels' => ['s1:26379'], 'service' => 'mymaster', 'username' => 'u', 'password' => '********'], $params->sentinel?->__debugInfo());
    }

    #[Test]
    #[Group('fail-closed')]
    public function thePasswordStaysOutOfStackTraces(): void
    {
        $failure = Trace::failureOf(static fn(): KeyValueConnectionParams => new KeyValueConnectionParams(port: 0, password: 'master-pw'));

        self::assertInstanceOf(ConfigurationException::class, $failure);
        self::assertStringContainsString('SensitiveParameterValue', $failure->getTraceAsString(), 'the trace holds the arguments');
        self::assertStringNotContainsString('master-pw', $failure->getTraceAsString());
        self::assertStringNotContainsString('master-pw', print_r($failure->getTrace(), true));
    }

    // ── Sentinel ─────────────────────────────────────────────────────────

    #[Test]
    public function sentinelAddressesAreReadInOrder(): void
    {
        $sentinel = new SentinelConfig(['10.0.0.1:26379', 'sentinel.internal:1', '[::1]:65535', 'fe80::1:26379'], 'cache-master.v2');

        self::assertSame([['10.0.0.1', 26379], ['sentinel.internal', 1], ['::1', 65535], ['fe80::1', 26379]], $sentinel->addresses);
        self::assertSame('cache-master.v2', $sentinel->service);
        self::assertNull($sentinel->username);
        self::assertSame('', $sentinel->password);
    }

    /** @param list<string> $sentinels */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('malformedSentinels')]
    public function aMalformedSentinelConfigurationIsRefused(array $sentinels, string $service, ?string $username, string $message): void
    {
        try {
            new SentinelConfig($sentinels, $service, $username);
            self::fail('The configuration was accepted.');
        } catch (ConfigurationException $error) {
            self::assertSame('[NS_6370] ' . $message, $error->getMessage());
        }
    }

    /** @return iterable<string, array{list<string>, string, ?string, string}> */
    public static function malformedSentinels(): iterable
    {
        $address = 'The option "sentinel.sentinels" must hold "host:port" addresses, with ports from 1 to 65535.';

        yield 'no Sentinel' => [[], 'mymaster', null, 'The option "sentinel.sentinels" must list at least one Sentinel address.'];
        yield 'no port' => [['10.0.0.1'], 'mymaster', null, $address];
        yield 'port 0' => [['10.0.0.1:0'], 'mymaster', null, $address];
        yield 'port 65536' => [['10.0.0.1:65536'], 'mymaster', null, $address];
        yield 'a port of six digits' => [['10.0.0.1:026379'], 'mymaster', null, $address];
        yield 'no host' => [[':26379'], 'mymaster', null, $address];
        yield 'a host with a space' => [['sentinel one:26379'], 'mymaster', null, $address];
        yield 'a trailing newline' => [["10.0.0.1:26379\n"], 'mymaster', null, $address];
        yield 'an empty service' => [['s1:26379'], '', null, 'The option "sentinel.service" must hold only letters, digits, ".", "_" or "-".'];
        yield 'a service with a space' => [['s1:26379'], 'my master', null, 'The option "sentinel.service" must hold only letters, digits, ".", "_" or "-".'];
        yield 'an empty username' => [['s1:26379'], 'mymaster', '', 'The option "sentinel.username" must not be empty or hold spaces or control characters.'];
        yield 'a username without a password' => [['s1:26379'], 'mymaster', 'app', 'The option "sentinel.username" needs a password: without one the connection would work as the default user. A user that Redis holds as nopass takes any.'];
    }

    #[Test]
    public function sentinelAddressesMustBeAList(): void
    {
        $this->expectExceptionObject(InvalidOptionException::noSentinels());

        /** @phpstan-ignore argument.type (the run-time check is the point) */
        new SentinelConfig(['a' => 's1:26379'], 'mymaster');
    }

    /** @return iterable<string, array{KeyValueConnectionParams, string}> */
    public static function persistentIds(): iterable
    {
        yield 'the defaults' => [new KeyValueConnectionParams(), 'kariricode-nosql:0:'];
        yield 'a database and a user' => [new KeyValueConnectionParams(database: 4, username: 'app', password: 'x'), 'kariricode-nosql:4:app'];
        yield 'a name' => [new KeyValueConnectionParams(database: 4, username: 'app', password: 'x', name: 'queue'), 'kariricode-nosql:4/queue:app'];
        yield 'a user whose name reads like one' => [new KeyValueConnectionParams(database: 4, username: '/queue:app', password: 'x'), 'kariricode-nosql:4:/queue:app'];
    }

    #[Test]
    #[DataProvider('persistentIds')]
    public function aPersistentSocketBelongsToADatabaseAUserAndAName(KeyValueConnectionParams $params, string $id): void
    {
        self::assertSame($id, $params->persistentId());
    }
}
