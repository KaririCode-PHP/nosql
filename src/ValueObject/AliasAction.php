<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

// ── ValueObject: AliasAction ─────────────────────────────────────────
// One alias added to an index or removed from it.
// ─────────────────────────────────────────────────────────────────────

/**
 * An action of `updateAliases()`, which applies all of its actions at
 * once: removing an alias from the old index and adding it to the new one
 * in the same call moves readers to the new index with no moment where
 * the alias points nowhere.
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
 * use KaririCode\NoSql\ValueObject\AliasAction;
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
 *         return new SearchResponse(200, '{"acknowledged":true}');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 *
 * $swap = [AliasAction::remove('orders-v1', 'orders'), AliasAction::add('orders-v2', 'orders')];
 * $search->updateAliases($swap);   // readers move to v2 in one step
 *
 * assert($swap[1]->action === 'add' && $swap[1]->index === 'orders-v2');
 * ```
 *
 * References: ADR-020; Elasticsearch, "Aliases API".
 *
 * @api
 */
final readonly class AliasAction
{
    private function __construct(
        public string $action,
        public string $index,
        public string $alias,
    ) {}

    public static function add(string $index, string $alias): self
    {
        return new self(action: 'add', index: $index, alias: $alias);
    }

    public static function remove(string $index, string $alias): self
    {
        return new self(action: 'remove', index: $index, alias: $alias);
    }
}
