<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\ValueObject;

use Closure;
use KaririCode\NoSql\Enum\ReadConcern;
use KaririCode\NoSql\Enum\ReadPreference;
use KaririCode\NoSql\Exception\ConfigurationException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\ValueObject\DocumentConnectionParams;
use KaririCode\NoSql\ValueObject\WriteConcern;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentConnectionParams::class)]
#[CoversClass(WriteConcern::class)]
final class DocumentConnectionParamsTest extends TestCase
{
    #[Test]
    public function theDefaultsReachALocalServerAndFailClosed(): void
    {
        $params = new DocumentConnectionParams(database: 'shop');

        self::assertSame('mongodb://127.0.0.1:27017/', $params->uri());
        self::assertSame($params->uri(), $params->endpoint());
        self::assertSame([
            'authSource' => 'admin',
            'tls' => false,
            'serverSelectionTimeoutMS' => 5000,
            'connectTimeoutMS' => 10000,
            'socketTimeoutMS' => 30000,
            'w' => 'majority',
            'wtimeoutMS' => 10000,
            'readPreference' => 'primary',
            'retryWrites' => true,
            'retryReads' => true,
        ], $params->uriOptions());
    }

    #[Test]
    public function everyOptionReachesTheDriver(): void
    {
        $params = new DocumentConnectionParams(
            database: 'shop',
            hosts: ['db1.internal:27017', 'db2.internal:27018', '[::1]:27019'],
            replicaSet: 'rs0',
            username: 'shop',
            password: 's3cr3t',
            authSource: 'users',
            tls: true,
            tlsCaFile: '/etc/ssl/mongo-ca.pem',
            appName: 'checkout',
            serverSelectionTimeout: 0.25,
            connectTimeout: 1.5,
            socketTimeout: 0.0001,
            writeConcern: new WriteConcern(w: 2, journal: true, timeoutMs: 0),
            readPreference: ReadPreference::SecondaryPreferred,
            readConcern: ReadConcern::Majority,
        );

        self::assertSame('mongodb://db1.internal:27017,db2.internal:27018,[::1]:27019/', $params->uri());
        self::assertSame([
            'authSource' => 'users',
            'tls' => true,
            'serverSelectionTimeoutMS' => 250,
            'connectTimeoutMS' => 1500,
            'socketTimeoutMS' => 1,
            'w' => 2,
            'wtimeoutMS' => 0,
            'readPreference' => 'secondaryPreferred',
            'retryWrites' => true,
            'retryReads' => true,
            'replicaSet' => 'rs0',
            'username' => 'shop',
            'password' => 's3cr3t',
            'tlsCAFile' => '/etc/ssl/mongo-ca.pem',
            'appname' => 'checkout',
            'journal' => true,
            'readConcernLevel' => 'majority',
        ], $params->uriOptions());
    }

    #[Test]
    public function anSrvHostAndADirectConnectionHaveTheirOwnForms(): void
    {
        $srv = new DocumentConnectionParams(database: 'shop', hosts: ['cluster0.example.net'], srv: true);
        $direct = new DocumentConnectionParams(database: 'shop', hosts: ['10.0.0.5'], directConnection: true, writeConcern: new WriteConcern(journal: false));

        self::assertSame('mongodb+srv://cluster0.example.net/', $srv->uri());
        self::assertArrayNotHasKey('directConnection', $srv->uriOptions());
        self::assertSame('mongodb://10.0.0.5/', $direct->uri());
        self::assertTrue($direct->uriOptions()['directConnection'] ?? null);
        self::assertFalse($direct->uriOptions()['journal'] ?? null);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theCredentialsStayOutOfTheConnectionStringAndTheDump(): void
    {
        $params = new DocumentConnectionParams(database: 'shop', username: 'shop', password: 's3cr3t');
        $anonymous = new DocumentConnectionParams(database: 'shop', password: 'ignored');

        self::assertStringNotContainsString('s3cr3t', $params->uri());
        self::assertStringNotContainsString('s3cr3t', print_r($params, true));
        self::assertStringContainsString('********', print_r($params, true));
        self::assertArrayNotHasKey('password', $anonymous->uriOptions());
        self::assertSame('', (new DocumentConnectionParams(database: 'shop'))->__debugInfo()['password']);
    }

    #[Test]
    public function theDumpShowsEverySettingButThePassword(): void
    {
        $concern = new WriteConcern(w: 2);
        $params = new DocumentConnectionParams(
            database: 'shop',
            hosts: ['db1:27017'],
            replicaSet: 'rs0',
            username: 'shop',
            password: 's3cr3t',
            authSource: 'users',
            tls: true,
            tlsCaFile: '/ca.pem',
            appName: 'checkout',
            serverSelectionTimeout: 1.0,
            connectTimeout: 2.0,
            socketTimeout: 3.0,
            writeConcern: $concern,
            readPreference: ReadPreference::Nearest,
            readConcern: ReadConcern::Local,
        );

        self::assertSame([
            'database' => 'shop',
            'hosts' => ['db1:27017'],
            'srv' => false,
            'replicaSet' => 'rs0',
            'username' => 'shop',
            'password' => '********',
            'authSource' => 'users',
            'tls' => true,
            'tlsCaFile' => '/ca.pem',
            'directConnection' => false,
            'appName' => 'checkout',
            'serverSelectionTimeout' => 1.0,
            'connectTimeout' => 2.0,
            'socketTimeout' => 3.0,
            'writeConcern' => $concern,
            'readPreference' => ReadPreference::Nearest,
            'readConcern' => ReadConcern::Local,
        ], $params->__debugInfo());
    }

    #[Test]
    public function aTimeoutIsRoundedToTheNearestMillisecond(): void
    {
        $options = (new DocumentConnectionParams(database: 'shop', serverSelectionTimeout: 1.0004, connectTimeout: 1.0006))->uriOptions();

        self::assertSame([1000, 1001], [$options['serverSelectionTimeoutMS'], $options['connectTimeoutMS']]);
    }

    #[Test]
    public function theLimitsOfEachNameAreAccepted(): void
    {
        $params = new DocumentConnectionParams(
            database: str_repeat('d', 63),
            hosts: [str_repeat('h', 253) . ':1', 'h:65535'],
            replicaSet: str_repeat('r', 64),
            username: str_repeat('u', 1024),
            authSource: '$external',
            appName: str_repeat('a', 128),
        );

        self::assertSame(63, strlen($params->database));
        self::assertSame('$external', $params->uriOptions()['authSource']);
    }

    /** @param Closure(): DocumentConnectionParams $build */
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

    /** @return iterable<string, array{Closure(): DocumentConnectionParams, string}> */
    public static function outOfRange(): iterable
    {
        $database = 'The option "database" must be 1 to 63 characters, none of them a space, a control character or one of /\."$*<>:|?.';
        $hosts = 'The option "hosts" must hold "host" or "host:port" entries, with a port from 1 to 65535 and none with srv.';

        yield 'an empty database' => [static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: ''), $database];
        yield 'a database of 64 characters' => [static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: str_repeat('d', 64)), $database];
        yield 'a database with a dot' => [static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop.v2'), $database];
        yield 'a database with a space' => [static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'my shop'), $database];
        yield 'a database with a dollar' => [static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop$'), $database];
        yield 'a database with a slash' => [static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'a/b'), $database];
        yield 'a database with a backslash' => [static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'a\\b'), $database];
        yield 'a database with a line break' => [static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: "shop\n"), $database];
        yield 'an auth source with a dot' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', authSource: 'a.b'),
            'The option "authSource" must be a database name or "$external".',
        ];
        yield 'no host' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', hosts: []),
            'The option "hosts" must be a list of at least one host.',
        ];
        yield 'hosts that are not a list' => [
            /** @phpstan-ignore argument.type (the run-time check is the point) */
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', hosts: [1 => 'db1']),
            'The option "hosts" must be a list of at least one host.',
        ];
        yield 'a host with a scheme' => [static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', hosts: ['mongodb://db1']), $hosts];
        yield 'a host with credentials' => [static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', hosts: ['user:pass@db1']), $hosts];
        yield 'port 0' => [static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', hosts: ['db1:0']), $hosts];
        yield 'port 65536' => [static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', hosts: ['db1:65536']), $hosts];
        yield 'a port of six digits' => [static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', hosts: ['db1:100000']), $hosts];
        yield 'a host of 254 characters' => [static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', hosts: [str_repeat('h', 254)]), $hosts];
        yield 'a host that is not a string' => [
            /** @phpstan-ignore argument.type (the run-time check is the point) */
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', hosts: [27017]),
            $hosts,
        ];
        yield 'an srv host with a port' => [static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', hosts: ['cluster0.example.net:27017'], srv: true), $hosts];
        yield 'two srv hosts' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', hosts: ['a.example.net', 'b.example.net'], srv: true),
            'The option "hosts" must hold exactly one host with srv or directConnection.',
        ];
        yield 'a direct connection to two hosts' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', hosts: ['db1', 'db2'], directConnection: true),
            'The option "hosts" must hold exactly one host with srv or directConnection.',
        ];
        yield 'srv and a direct connection' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', hosts: ['cluster0.example.net'], srv: true, directConnection: true),
            'The option "directConnection" cannot be used with srv.',
        ];
        yield 'a replica set with a space' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', replicaSet: 'rs 0'),
            'The option "replicaSet" must be 1 to 64 letters, digits, ".", "_" or "-".',
        ];
        yield 'a replica set of 65 characters' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', replicaSet: str_repeat('r', 65)),
            'The option "replicaSet" must be 1 to 64 letters, digits, ".", "_" or "-".',
        ];
        yield 'an empty username' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', username: ''),
            'The option "username" must not be empty or hold control characters.',
        ];
        yield 'a username with a line break' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', username: "shop\nadmin"),
            'The option "username" must not be empty or hold control characters.',
        ];
        yield 'an app name of 129 characters' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', appName: str_repeat('a', 129)),
            'The option "appName" must be 1 to 128 printable ASCII characters.',
        ];
        yield 'an app name with a tab' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', appName: "check\tout"),
            'The option "appName" must be 1 to 128 printable ASCII characters.',
        ];
        yield 'a CA file without TLS' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', tlsCaFile: '/etc/ssl/ca.pem'),
            'The option "tlsCaFile" must be a file path, and needs tls.',
        ];
        yield 'an empty CA file' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', tls: true, tlsCaFile: ''),
            'The option "tlsCaFile" must be a file path, and needs tls.',
        ];
        yield 'a CA file with a NUL' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', tls: true, tlsCaFile: "/etc/ca\0.pem"),
            'The option "tlsCaFile" must be a file path, and needs tls.',
        ];
        yield 'a server selection timeout of zero' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', serverSelectionTimeout: 0.0),
            'The option "serverSelectionTimeout" must be a number of seconds above zero.',
        ];
        yield 'a negative connect timeout' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', connectTimeout: -1.0),
            'The option "connectTimeout" must be a number of seconds above zero.',
        ];
        yield 'an infinite socket timeout' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', socketTimeout: INF),
            'The option "socketTimeout" must be a number of seconds above zero.',
        ];
        yield 'w 0' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', writeConcern: new WriteConcern(w: 0)),
            'The option "w" must be at least 1: an unacknowledged write hides its failures.',
        ];
        yield 'a tag with a space' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', writeConcern: new WriteConcern(w: 'two dcs')),
            'The option "w" must be "majority" or a tag name of letters, digits, ".", "_" or "-".',
        ];
        yield 'a tag of 65 characters' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', writeConcern: new WriteConcern(w: str_repeat('t', 65))),
            'The option "w" must be "majority" or a tag name of letters, digits, ".", "_" or "-".',
        ];
        yield 'a negative write timeout' => [
            static fn(): DocumentConnectionParams => new DocumentConnectionParams(database: 'shop', writeConcern: new WriteConcern(timeoutMs: -1)),
            'The option "timeoutMs" must be 0 or more milliseconds.',
        ];
    }

    #[Test]
    public function aTagNamesTheMembersThatAcknowledge(): void
    {
        $concern = new WriteConcern(w: 'twoDatacenters', timeoutMs: 1);

        self::assertSame(['twoDatacenters', null, 1], [$concern->w, $concern->journal, $concern->timeoutMs]);
        self::assertSame(1, (new WriteConcern(w: 1))->w);
        self::assertSame(str_repeat('t', 64), (new WriteConcern(w: str_repeat('t', 64)))->w);
    }

    /**
     * After 127 calls PHP compiles the method, when `opcache.jit` is `tracing`. Before 8.4.29 and 8.5.14 the port of a host was lost from
     * then on (php-src GH-25359). The JIT cannot be switched on in a running process, so the calls have one of their own.
     * and the process ran without an end.
     */
    #[Test]
    public function aWorkerWithTheTracingJitReadsEveryHost(): void
    {
        $script = <<<'PHP'
            require $argv[1];
            for ($i = 0; $i < 300; ++$i) {
                $uri = (new KaririCode\NoSql\ValueObject\DocumentConnectionParams(database: 'shop', hosts: ["db{$i}.example:27018"]))->uri();
                if ($uri !== "mongodb://db{$i}.example:27018/") {
                    exit($uri);
                }
            }
            echo 'every host is read';
            PHP;
        $command = [PHP_BINARY];
        foreach (['opcache.enable_cli=1', 'opcache.jit=tracing', 'opcache.jit_buffer_size=16M', 'opcache.file_update_protection=0', 'pcov.enabled=0', 'xdebug.mode=off', 'max_execution_time=20'] as $option) {
            array_push($command, '-d', $option);
        }
        array_push($command, '-r', $script, dirname(__DIR__, 3) . '/vendor/autoload.php');

        $process = proc_open($command, [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($process);

        self::assertSame('every host is read', $output);
    }
}
