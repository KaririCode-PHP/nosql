<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Support;

use KaririCode\NoSql\Contract\Search\SearchConnection;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\ValueObject\SearchRequest;
use KaririCode\NoSql\ValueObject\SearchResponse;
use LogicException;

/**
 * A search connection that answers from a script, in order, and keeps
 * every request it was given, so a test sees exactly what the client
 * built and how it read each answer.
 */
final class ScriptedSearchConnection implements SearchConnection
{
    /** @var list<SearchRequest> */
    public array $requests = [];

    /** @var list<SearchResponse|NoSqlException> */
    private array $script;

    public function __construct(SearchResponse|NoSqlException ...$script)
    {
        $this->script = array_values($script);
    }

    /** @param array<array-key, mixed> $body */
    public static function json(int $status, array $body, ?int $retryAfterSeconds = null): SearchResponse
    {
        return new SearchResponse(status: $status, body: json_encode($body, JSON_THROW_ON_ERROR), retryAfterSeconds: $retryAfterSeconds);
    }

    #[\Override]
    public function send(SearchRequest $request): SearchResponse
    {
        $this->requests[] = $request;
        $next = array_shift($this->script) ?? throw new LogicException('The script has no answer left.');

        return $next instanceof NoSqlException ? throw $next : $next;
    }

    /** The body of the request at that position, decoded. */
    public function body(int $position): mixed
    {
        return json_decode((string) $this->requests[$position]->body, true, flags: JSON_THROW_ON_ERROR);
    }

    #[\Override]
    public function connect(): void {}

    #[\Override]
    public function disconnect(): void {}

    #[\Override]
    public function isConnected(): bool
    {
        return true;
    }

    #[\Override]
    public function ping(): bool
    {
        return true;
    }
}
