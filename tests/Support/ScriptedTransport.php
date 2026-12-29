<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Support;

use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ConnectionFailedException;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;
use LogicException;

/**
 * A service-client transport that answers from a script, in order, and
 * keeps every request it was given, so HttpSearchConnection's suite sees
 * exactly what would go on the wire without a server.
 */
final class ScriptedTransport implements Transport
{
    /** @var list<ServiceRequest> */
    public array $requests = [];

    /** @var list<ServiceResponse|ServiceClientException> */
    private array $script;

    public function __construct(ServiceResponse|ServiceClientException ...$script)
    {
        $this->script = array_values($script);
    }

    /** @param array<string, string> $headers */
    public static function answer(int $status, mixed $body = '', array $headers = []): ServiceResponse
    {
        return new ServiceResponse(statusCode: $status, body: $body, headers: $headers);
    }

    public static function refused(): TransportException
    {
        return ConnectionFailedException::streamNotOpened('search');
    }

    #[\Override]
    public function send(ServiceRequest $request): ServiceResponse
    {
        $this->requests[] = $request;
        $next = array_shift($this->script) ?? throw new LogicException('No answer is scripted for this request.');

        return $next instanceof ServiceResponse ? $next : throw $next;
    }

    #[\Override]
    public function supports(Protocol $protocol): bool
    {
        return $protocol === Protocol::Http;
    }

    /** The URL a request would go to: its endpoint and its path. */
    public function url(int $position): string
    {
        $metadata = ($this->requests[$position] ?? throw new LogicException("No request was sent at {$position}."))->metadata;
        $endpoint = $metadata['_endpoint'] ?? '';
        $path = $metadata['path'] ?? '';

        return (is_string($endpoint) ? $endpoint : '') . (is_string($path) ? $path : '');
    }

    public function sent(int $position): ServiceRequest
    {
        return $this->requests[$position] ?? throw new LogicException("No request was sent at {$position}.");
    }
}
