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
 *     $search->updateAliases([AliasAction::remove('orders-v1', 'orders'), AliasAction::add('orders-v2', 'orders')]);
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
