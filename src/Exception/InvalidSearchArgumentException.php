<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use JsonException;
use KaririCode\Exception\ValidationException;
use Throwable;

// ── Exception: InvalidSearchArgumentException ────────────────────────
// A search argument refused before sending (code 6306).
// ─────────────────────────────────────────────────────────────────────

/**
 * A name, id, body or option the cluster would refuse or read as a
 * pattern, caught before it is sent.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Validation failure, code NS_6306
 * (NoSqlCode::InvalidSearchArgument). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
 * ArgumentException, so a catch of that name takes it with the other
 * failures of its block.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\Search\SearchConnection;
 * use KaririCode\NoSql\Core\Search\RestSearchClient;
 * use KaririCode\NoSql\Exception\InvalidSearchArgumentException;
 * use KaririCode\NoSql\ValueObject\SearchRequest;
 * use KaririCode\NoSql\ValueObject\SearchResponse;
 *
 * // stands in for the cluster: it answers as Elasticsearch would
 * $cluster = new class implements SearchConnection {
 *     public function connect(): void {}
 *     public function disconnect(): void {}
 *     public function isConnected(): bool { return true; }
 *     public function ping(): bool { return true; }
 *
 *     public function send(SearchRequest $request): SearchResponse
 *     {
 *         return new SearchResponse(200, '{}');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 * // refused before it is sent: an index name is lowercase
 * try {
 *     $search->get('Orders', '1');
 * } catch (InvalidSearchArgumentException $e) {
 *     $refused = $e->command;
 * }
 * assert(isset($refused));
 * assert($refused === 'get');
 * ```
 *
 * References: ADR-020; KaririCode Specification 4.8.1 §8.4; ADR-006,
 * ADR-022.
 *
 * @api
 */
final class InvalidSearchArgumentException extends ValidationException implements ArgumentException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: NoSqlCode::InvalidSearchArgument, message: $message, previous: $previous);
    }

    public static function refusedByTransport(string $command, Throwable $previous): self
    {
        $failure = new self($command . ': the HTTP transport refused to send the request; the previous exception says why.', $previous);
        $failure->command = $command;

        return $failure;
    }

    public static function seqNoWithoutPrimaryTerm(): self
    {
        $failure = new self('write: ifSeqNo and ifPrimaryTerm go together.');
        $failure->command = 'write';

        return $failure;
    }

    public static function invalidSeqNoOrPrimaryTerm(): self
    {
        $failure = new self('write: ifSeqNo must be 0 or more and ifPrimaryTerm 1 or more.');
        $failure->command = 'write';

        return $failure;
    }

    public static function requestMethod(): self
    {
        $failure = new self('request: the method must be GET, HEAD, POST, PUT or DELETE.');
        $failure->command = 'request';

        return $failure;
    }

    public static function requestPath(): self
    {
        $failure = new self('request: the path must start with "/" and hold no "..", "?", "#", space or control character.');
        $failure->command = 'request';

        return $failure;
    }

    public static function requestContentType(): self
    {
        $failure = new self('request: the content type must be application/json or application/x-ndjson.');
        $failure->command = 'request';

        return $failure;
    }

    public static function requestOperation(): self
    {
        $failure = new self('request: the operation must be a name of letters, digits and "_".');
        $failure->command = 'request';

        return $failure;
    }

    public static function safeOnlyForPost(): self
    {
        $failure = new self('request: only a POST is marked safe: GET and HEAD are safe already, PUT and DELETE change the cluster.');
        $failure->command = 'request';

        return $failure;
    }

    public static function queryParameterNotString(): self
    {
        $failure = new self('request: the query parameters must be strings.');
        $failure->command = 'request';

        return $failure;
    }

    public static function indexName(string $command): self
    {
        $failure = new self($command . ': a name of an index, alias or template is lowercase, 1 to 255 bytes, not "." or "..", does not start with "-", "_" or "+", and holds no wildcard, comma, space or any of \\ / ? " < > | # : %.');
        $failure->command = $command;

        return $failure;
    }

    public static function documentId(string $command): self
    {
        $failure = new self($command . ': an id is 1 to 512 bytes of UTF-8, and not "." or "..".');
        $failure->command = $command;

        return $failure;
    }

    public static function target(string $command): self
    {
        $failure = new self($command . ': the target must be one or more index, alias or pattern names; a pattern may hold "*".');
        $failure->command = $command;

        return $failure;
    }

    public static function noIds(): self
    {
        $failure = new self('mget: the ids must be a list of at least one string.');
        $failure->command = 'mget';

        return $failure;
    }

    public static function noBulkActions(): self
    {
        $failure = new self('bulk: the actions must be a list of at least one.');
        $failure->command = 'bulk';

        return $failure;
    }

    public static function notABulkAction(): self
    {
        $failure = new self('bulk: each action must be a SearchBulkAction.');
        $failure->command = 'bulk';

        return $failure;
    }

    public static function bodyNotAnObject(string $command): self
    {
        $failure = new self($command . ': a body must be a JSON object: an array with string keys.');
        $failure->command = $command;

        return $failure;
    }

    public static function bodyNotEncodable(string $command, JsonException $previous): self
    {
        $failure = new self($command . ': the body must encode as JSON: valid UTF-8, no resource, no NaN or infinity.', $previous);
        $failure->command = $command;

        return $failure;
    }

    public static function pageSize(): self
    {
        $failure = new self('scan: the page size is 1 to 10000 and takes the place of size and from in the body.');
        $failure->command = 'scan';

        return $failure;
    }

    public static function emptyQuery(): self
    {
        $failure = new self('deleteByQuery: the query must not be empty; to delete every document, ask for match_all.');
        $failure->command = 'deleteByQuery';

        return $failure;
    }

    public static function noAliasActions(): self
    {
        $failure = new self('updateAliases: the actions must be a list of at least one.');
        $failure->command = 'updateAliases';

        return $failure;
    }

    public static function notAnAliasAction(): self
    {
        $failure = new self('updateAliases: each action must be an AliasAction.');
        $failure->command = 'updateAliases';

        return $failure;
    }

    public static function docAsUpsertOutsideUpdate(string $command): self
    {
        $failure = new self($command . ': docAsUpsert applies to update only.');
        $failure->command = $command;

        return $failure;
    }

    public static function sequenceNumberOnCreate(string $command): self
    {
        $failure = new self($command . ': a sequence number names a version of an existing document: create takes none.');
        $failure->command = $command;

        return $failure;
    }

    public static function documentNotAnObject(string $command): self
    {
        $failure = new self($command . ': the document, changes, mappings or template must be a JSON object: an array with string keys.');
        $failure->command = $command;

        return $failure;
    }
}
