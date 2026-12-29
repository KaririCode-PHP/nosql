<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\ValueObject;

use Closure;
use KaririCode\NoSql\Exception\ConfigurationException;
use KaririCode\NoSql\Tests\Support\Trace;
use KaririCode\NoSql\ValueObject\SearchConnectionParams;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SearchConnectionParams::class)]
final class SearchConnectionParamsTest extends TestCase
{
    #[Test]
    public function theDefaultIsALocalNodeWithoutCredentials(): void
    {
        $params = new SearchConnectionParams();

        self::assertSame(['http://127.0.0.1:9200'], $params->hosts);
        self::assertSame('http://127.0.0.1:9200', $params->endpoint());
        self::assertNull($params->authorization());
    }

    #[Test]
    public function hostsKeepTheirPathAndLoseTheTrailingSlashAndADefaultPort(): void
    {
        $params = new SearchConnectionParams(hosts: ['https://search1.internal:9200/', 'https://proxy.internal/es/', 'http://[::1]:9201', 'http://localhost', 'https://s.internal:443', 'http://s.internal:80/']);

        self::assertSame(['https://search1.internal:9200', 'https://proxy.internal/es', 'http://[::1]:9201', 'http://localhost', 'https://s.internal', 'http://s.internal'], $params->hosts);
        self::assertSame('https://search1.internal:9200,https://proxy.internal/es,http://[::1]:9201,http://localhost,https://s.internal,http://s.internal', $params->endpoint());
    }

    #[Test]
    public function eachHostIsAServiceClientEndpoint(): void
    {
        $params = new SearchConnectionParams(hosts: ['https://proxy.internal/es/', 'http://[::1]:9201', 'http://localhost', 'https://10.0.0.1']);

        self::assertSame(
            [['proxy.internal', 443, true, '/es'], ['::1', 9201, false, ''], ['localhost', 80, false, ''], ['10.0.0.1', 443, true, '']],
            array_map(static fn(ServiceEndpoint $endpoint): array => [$endpoint->host, $endpoint->port, $endpoint->tls, $endpoint->basePath], $params->endpoints),
        );
        self::assertSame(array_fill(0, 4, Protocol::Http), array_map(static fn(ServiceEndpoint $endpoint): Protocol => $endpoint->protocol, $params->endpoints));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aHostThatIsNotAHostNameOrAnAddressFailsWithTheCause(): void
    {
        try {
            new SearchConnectionParams(hosts: ['http://search_1.internal:9200']);
            self::fail('The host was accepted.');
        } catch (ConfigurationException $error) {
            self::assertSame('[NS_6370] The option "hosts" must name each host by a host name or an IP address.', $error->getMessage());
            self::assertInstanceOf(ServiceClientException::class, $error->getPrevious());
        }
    }

    #[Test]
    public function plainHttpToAnyHostIsAllowedWithoutCredentials(): void
    {
        $params = new SearchConnectionParams(hosts: ['http://search.internal:9200', 'http://10.0.0.2:1', 'http://10.0.0.3:65535']);

        self::assertSame(['http://search.internal:9200', 'http://10.0.0.2:1', 'http://10.0.0.3:65535'], $params->hosts);
        self::assertNull($params->authorization());
    }

    #[Test]
    public function theLoopbackIsKnownWhateverTheCaseOfItsName(): void
    {
        $params = new SearchConnectionParams(hosts: ['http://LOCALHOST:9200', 'http://LocalHost'], username: 'app', password: 'pw');

        self::assertSame('Basic ' . base64_encode('app:pw'), $params->authorization());
    }

    #[Test]
    public function credentialsBecomeTheAuthorizationHeader(): void
    {
        $basic = new SearchConnectionParams(hosts: ['https://s.internal'], username: 'app', password: 'p:w');
        $key = new SearchConnectionParams(hosts: ['https://s.internal'], apiKey: 'aWQ6a2V5');
        $loopback = new SearchConnectionParams(hosts: ['http://127.0.0.1:9200', 'http://localhost:9201', 'http://[::1]'], username: 'app');

        self::assertSame('Basic ' . base64_encode('app:p:w'), $basic->authorization());
        self::assertSame('ApiKey aWQ6a2V5', $key->authorization());
        self::assertSame('Basic ' . base64_encode('app:'), $loopback->authorization());
    }

    #[Test]
    public function theDumpHidesTheSecrets(): void
    {
        $params = new SearchConnectionParams(hosts: ['https://s.internal'], username: 'app', password: 's3cr3t');

        self::assertSame(['hosts' => ['https://s.internal'], 'username' => 'app', 'password' => '********', 'apiKey' => ''], $params->__debugInfo());
        self::assertSame('********', (new SearchConnectionParams(hosts: ['https://s.internal'], apiKey: 'abc'))->__debugInfo()['apiKey']);
        self::assertSame('', (new SearchConnectionParams())->__debugInfo()['password']);
        self::assertStringNotContainsString('s3cr3t', print_r($params, true));
    }

    /** @param Closure(): SearchConnectionParams $build */
    #[Test]
    #[DataProvider('refusedCredentials')]
    #[Group('fail-closed')]
    public function refusedCredentialsStayOutOfTheTrace(Closure $build): void
    {
        $failure = Trace::failureOf($build);
        $calls = Trace::ofPackage($failure);

        self::assertInstanceOf(ConfigurationException::class, $failure);
        self::assertStringContainsString('SensitiveParameterValue', $calls, 'the trace holds the arguments');
        self::assertStringNotContainsString('s3cret', $calls . $failure->getMessage());
    }

    /** @return iterable<string, array{Closure(): SearchConnectionParams}> */
    public static function refusedCredentials(): iterable
    {
        yield 'a key with the new line of its file' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://s'], apiKey: "s3cret\n")];
        yield 'a password beside a wrong user' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://s'], username: 'a:b', password: 's3cret')];
        yield 'a password without a user' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://s'], password: 's3cret')];
        yield 'a key beside a user' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://s'], username: 'app', password: 's3cret', apiKey: 's3cret')];
        yield 'a password in the URL' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: [sprintf('https://app:%s@s', 's3cret')])];
    }

    /** @param Closure(): SearchConnectionParams $build */
    #[Test]
    #[DataProvider('outOfRange')]
    #[Group('fail-closed')]
    public function aSettingOutOfRangeFailsWhenTheParametersAreBuilt(Closure $build, string $message): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage($message);

        $build();
    }

    /** @return iterable<string, array{Closure(): SearchConnectionParams, string}> */
    public static function outOfRange(): iterable
    {
        $hosts = '[NS_6370] The option "hosts" must hold http or https URLs with a host, an optional port and path, and no credentials, query or fragment.';

        yield 'no host' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: []), '[NS_6370] The option "hosts" must be a list of at least one base URL.'];
        /** @phpstan-ignore argument.type (the run-time check is the point) */
        yield 'hosts keyed by name' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['a' => 'http://x']), 'must be a list of at least one base URL'];
        /** @phpstan-ignore argument.type (the run-time check is the point) */
        yield 'a host that is not a string' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: [9200]), $hosts];
        yield 'another scheme' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['ftp://s']), $hosts];
        yield 'no scheme' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['s.internal:9200']), $hosts];
        yield 'credentials in the URL' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://u:p@s']), $hosts];
        yield 'a user without password in the URL' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://u@s']), $hosts];
        yield 'a query' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://s/?pretty']), $hosts];
        yield 'a fragment' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://s/#x']), $hosts];
        yield 'port zero' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://s:0']), $hosts];
        yield 'a port past 65535' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://s:65536']), $hosts];
        yield 'a URL without a host' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['http:///es']), $hosts];
        yield 'a space' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://s .internal']), $hosts];
        yield 'empty' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['']), $hosts];
        yield 'a user and a key' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://s'], username: 'a', apiKey: 'k'), '[NS_6370] The option "apiKey" cannot be used with a username.'];
        yield 'an empty user' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://s'], username: ''), 'The option "username" must not be empty or hold a colon or a control character.'];
        yield 'a colon in the user' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://s'], username: 'a:b'), 'The option "username"'];
        yield 'a password without user' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://s'], password: 'p'), 'The option "password" needs a username.'];
        yield 'a key with a space' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://s'], apiKey: 'a b'), 'The option "apiKey" must be the encoded key the cluster returned.'];
        yield 'credentials over http' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['https://s', 'http://s2'], username: 'a'), 'The option "hosts" must use https to send credentials, unless the host is the loopback.'];
        yield 'a key over http' => [static fn(): SearchConnectionParams => new SearchConnectionParams(hosts: ['http://10.0.0.1:9200'], apiKey: 'k'), 'must use https to send credentials'];
    }
}
