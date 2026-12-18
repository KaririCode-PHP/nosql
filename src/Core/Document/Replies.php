<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Document;

use IteratorIterator;
use KaririCode\NoSql\Enum\ReplyShape;
use KaririCode\NoSql\Exception\UnexpectedDocumentReplyException;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use Traversable;

// ── Document: Replies ────────────────────────────────────────────────
// The replies of the MongoDB library in the types the family returns.
// ─────────────────────────────────────────────────────────────────────

/**
 * Checks that a document is a PHP array, as the connection's type map
 * makes every document, and turns the cursors, iterators and keyed
 * arrays of the library into lists. A document of another type is
 * UnexpectedReplyException (6228), never cast.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: iterating a cursor fetches its batches from the server.
 *
 * Example:
 *
 *     $files = Replies::documents('find', $bucket->find($filter));
 *
 * References: ADR-017.
 *
 * @internal
 */
final class Replies
{
    /**
     * @return array<array-key, mixed>
     *
     * @throws UnexpectedReplyException for a document that is not an array
     */
    public static function document(string $command, mixed $document): array
    {
        return is_array($document) ? $document : throw UnexpectedDocumentReplyException::forCommand(command: $command, expected: ReplyShape::Document, reply: $document);
    }

    /**
     * @param Traversable<mixed> $documents a cursor, read to its end
     *
     * @return list<array<array-key, mixed>>
     *
     * @throws UnexpectedReplyException for a document that is not an array
     */
    public static function documents(string $command, Traversable $documents): array
    {
        $cursor = new IteratorIterator($documents);
        $list = [];

        for ($cursor->rewind(); $cursor->valid(); $cursor->next()) {
            $list[] = self::document($command, $cursor->current());
        }

        return $list;
    }

    /**
     * @template T
     *
     * @param iterable<T> $values
     *
     * @return list<T>
     */
    public static function values(iterable $values): array
    {
        $list = [];

        foreach ($values as $value) {
            $list[] = $value;
        }

        return $list;
    }
}
