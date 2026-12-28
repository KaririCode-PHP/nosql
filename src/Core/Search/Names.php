<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Search;

use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\InvalidSearchArgumentException;

// ── Search: Names ────────────────────────────────────────────────────
// The index, alias, template and id rules, checked before sending.
// ─────────────────────────────────────────────────────────────────────

/**
 * Refuses what the servers would refuse, or worse, accept: a wildcard or
 * a comma where one index is meant (OpenSearch deletes every index a
 * pattern matches; Elasticsearch refuses), a `%`, which the servers decode
 * in a path, an upper-case name, a name that starts with `-`, `_` or `+`,
 * a path character, an id of more than 512 bytes or one that is a dot
 * segment. Patterns with `*` pass only where a method reads. Each rule
 * fails with ArgumentException (6306).
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     Names::index('deleteIndex', 'orders-*'); // ArgumentException: a pattern is no index name
 *
 * References: ADR-020; Elasticsearch, "Create index API", path parameters.
 *
 * @internal
 */
final class Names
{
    private const string NAME = '/\A(?![-_+])(?!\.\.?\z)[^A-Z\\\\\/*?"<>|\s,#:%]{1,255}\z/u';

    private const string PATTERN = '/\A(?![-_+])(?!\.\.?\z)[^A-Z\\\\\/?"<>|\s,#:%]{1,255}\z/u';

    /** One index, alias or template, by its exact name: the path segment it becomes. */
    public static function index(string $command, string $name): string
    {
        if (strlen($name) > 255 || preg_match(self::NAME, $name) !== 1) {
            throw InvalidSearchArgumentException::indexName($command);
        }

        return $name;
    }

    /**
     * Indexes, aliases or patterns a read targets, joined as the path segment.
     *
     * @param string|array<array-key, mixed> $target
     */
    public static function target(string $command, string|array $target): string
    {
        $names = is_string($target) ? [$target] : $target;

        if ($names === [] || !array_is_list($names)) {
            throw InvalidSearchArgumentException::target($command);
        }

        return implode(',', array_map(static fn(mixed $name): string => self::pattern($command, $name), $names));
    }

    /** A document id, encoded for the path. */
    public static function id(string $command, string $id): string
    {
        if ($id === '' || strlen($id) > 512 || $id === '.' || $id === '..' || preg_match('//u', $id) !== 1) {
            throw InvalidSearchArgumentException::documentId($command);
        }

        return rawurlencode($id);
    }

    private static function pattern(string $command, mixed $name): string
    {
        return is_string($name) && strlen($name) <= 255 && preg_match(self::PATTERN, $name) === 1 ? $name : throw InvalidSearchArgumentException::target($command);
    }

}
