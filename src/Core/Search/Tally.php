<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Search;

use KaririCode\NoSql\Enum\ReplyShape;
use KaririCode\NoSql\Enum\WriteResult;
use KaririCode\NoSql\Exception\UnexpectedSearchReplyException;
use KaririCode\NoSql\ValueObject\SearchBulkResult;

// ── Search: Tally ────────────────────────────────────────────────────
// Counts the items of a bulk answer and finds the ones that failed.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads the `items` of a `_bulk` answer in the order the actions were
 * sent: an item with an error object is a failure, recorded by its
 * position with its error type; any other is counted by its result
 * (a delete of a missing document is `not_found`, not a failure). The
 * id of every item is kept, generated ids included.
 *
 * Preconditions: `$reply` is the answer of a `_bulk` request.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     [$result, $failures] = Tally::of($reply); // $failures: [1 => 'version_conflict_engine_exception']
 *
 * References: ADR-020; Elasticsearch, "Bulk API", response body.
 *
 * @internal
 */
final class Tally
{
    /**
     * @return array{SearchBulkResult, array<int, string>}
     */
    public static function of(Reply $reply): array
    {
        $counts = array_fill_keys(array_map(static fn(WriteResult $result): string => $result->value, WriteResult::cases()), 0);
        $failures = [];
        $ids = [];

        foreach ($reply->replies('items') as $position => $item) {
            $outcome = $item->reply((string) array_key_first($item->body));
            $ids[] = $outcome->string('_id');

            if (array_key_exists('error', $outcome->body)) {
                $type = Failures::type($outcome->body);
                $failures[$position] = $type === '' ? 'error' : $type;

                continue;
            }

            $result = WriteResult::tryFrom($outcome->string('result')) ?? throw UnexpectedSearchReplyException::forRequest(command: 'bulk', expected: ReplyShape::KnownResult, reply: $outcome->string('result'));
            ++$counts[$result->value];
        }

        $result = new SearchBulkResult(
            created: $counts['created'],
            updated: $counts['updated'],
            deleted: $counts['deleted'],
            notFound: $counts['not_found'],
            noop: $counts['noop'],
            failed: count($failures),
            ids: $ids,
            tookMs: $reply->int('took'),
        );

        return [$result, $failures];
    }
}
