<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

// ── ValueObject: SearchBulkAction ────────────────────────────────────
// One index, create, update or delete of a search bulk request.
// ─────────────────────────────────────────────────────────────────────

/**
 * An action `bulk()` sends with the others in one `_bulk` request, built
 * by the named constructor of its kind. `index` writes the document
 * whole (under a new id when none is given), `create` fails when the id
 * exists, `update` merges the changes into the document (creating it
 * from them with `$upsert`), and `delete` removes it. Names and ids are
 * checked when the request is built.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\Search\SearchConnection;
 * use KaririCode\NoSql\Core\Search\RestSearchClient;
 * use KaririCode\NoSql\ValueObject\SearchBulkAction;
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
 *         return new SearchResponse(200, '{"took":5,"errors":false,"items":[{"index":{"_id":"1042","status":201,'
 *             . '"result":"created"}},{"delete":{"_id":"1001","status":200,"result":"de'
 *             . 'leted"}}]}');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 *
 * $result = $search->bulk([
 *     SearchBulkAction::index('orders', ['total' => 99.9], '1042'),
 *     SearchBulkAction::delete('orders', '1001'),
 * ]);
 * assert($result->created === 1 && $result->deleted === 1);
 * ```
 *
 * References: ADR-020; Elasticsearch, "Bulk API".
 *
 * @api
 */
final readonly class SearchBulkAction
{
    /**
     * @param array<string, mixed> $document
     */
    private function __construct(
        public string $action,
        public string $index,
        public ?string $id,
        public array $document,
        public bool $upsert,
    ) {}

    /** @param array<string, mixed> $document */
    public static function index(string $index, array $document, ?string $id = null): self
    {
        return new self(action: 'index', index: $index, id: $id, document: $document, upsert: false);
    }

    /** @param array<string, mixed> $document */
    public static function create(string $index, string $id, array $document): self
    {
        return new self(action: 'create', index: $index, id: $id, document: $document, upsert: false);
    }

    /** @param array<string, mixed> $changes */
    public static function update(string $index, string $id, array $changes, bool $upsert = false): self
    {
        return new self(action: 'update', index: $index, id: $id, document: $changes, upsert: $upsert);
    }

    public static function delete(string $index, string $id): self
    {
        return new self(action: 'delete', index: $index, id: $id, document: [], upsert: false);
    }
}
