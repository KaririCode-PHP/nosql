<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\KeyValue;

use KaririCode\NoSql\Enum\ReplyShape;
use KaririCode\NoSql\Exception\UnexpectedKeyValueReplyException;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use KaririCode\NoSql\ValueObject\PendingEntry;
use KaririCode\NoSql\ValueObject\StreamInfo;

// ── KeyValue: Replies ────────────────────────────────────────────────
// Turns a normalised reply into the PHP type its command returns.
// ─────────────────────────────────────────────────────────────────────

/**
 * Decodes the replies of the Redis commands RedisKeyValueClient sends,
 * from the shape every RedisConnection returns (true for a status, null
 * for nil, int, string, lists of these) into the types of the command
 * groups. Each decoder checks the reply against the Redis command
 * reference and throws UnexpectedReplyException otherwise: a reply is
 * never cast into shape, which is how the 4.0.0 tarball turned error
 * replies into 0 and false. Scores accept the `inf`, `+inf` and `-inf`
 * Redis writes for infinite scores.
 *
 * Preconditions: `$command` names the command, for the error message.
 *
 * Thread-safety: stateless; every method is a pure function.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Core\KeyValue\Replies;
 *
 * $scores = Replies::scores('ZRANGE', ['ana', '9500', 'bia', 'inf']);
 *
 * assert($scores === ['ana' => 9500.0, 'bia' => INF]);
 * ```
 *
 * References: ADR-012; Redis command reference, "RESP2 Reply" of each
 * command; Redis documentation, "Sorted sets" (infinite scores).
 *
 * @api
 */
final class Replies
{
    public static function integer(string $command, mixed $reply): int
    {
        return is_int($reply) ? $reply : self::unexpected(command: $command, expected: ReplyShape::Integer, reply: $reply);
    }

    public static function boolean(string $command, mixed $reply): bool
    {
        return match ($reply) {
            1 => true,
            0 => false,
            default => self::unexpected(command: $command, expected: ReplyShape::ZeroOrOne, reply: $reply),
        };
    }

    public static function status(string $command, mixed $reply): void
    {
        // phpredis reports every status reply as true; Predis keeps the text.
        if ($reply !== true && $reply !== 'OK') {
            self::unexpected(command: $command, expected: ReplyShape::StatusOk, reply: $reply);
        }
    }

    /** The reply of a command queued in a transaction. */
    public static function queued(string $command, mixed $reply): void
    {
        if ($reply !== true && $reply !== 'QUEUED') {
            self::unexpected(command: $command, expected: ReplyShape::StatusQueued, reply: $reply);
        }
    }

    public static function string(string $command, mixed $reply): string
    {
        return is_string($reply) ? $reply : self::unexpected(command: $command, expected: ReplyShape::String, reply: $reply);
    }

    public static function nullableString(string $command, mixed $reply): ?string
    {
        return $reply === null || is_string($reply) ? $reply : self::unexpected(command: $command, expected: ReplyShape::NullableString, reply: $reply);
    }

    public static function nullableInteger(string $command, mixed $reply): ?int
    {
        return $reply === null || is_int($reply) ? $reply : self::unexpected(command: $command, expected: ReplyShape::NullableInteger, reply: $reply);
    }

    public static function float(string $command, mixed $reply): float
    {
        if (!is_string($reply)) {
            self::unexpected(command: $command, expected: ReplyShape::Number, reply: $reply);
        }

        return match (strtolower($reply)) {
            'inf', '+inf' => INF,
            '-inf' => -INF,
            default => is_numeric($reply) ? (float) $reply : self::unexpected(command: $command, expected: ReplyShape::Number, reply: $reply),
        };
    }

    public static function nullableFloat(string $command, mixed $reply): ?float
    {
        return $reply === null ? null : self::float($command, $reply);
    }

    /** @return list<mixed> the elements of an array reply, each in the connection's shape */
    public static function values(string $command, mixed $reply): array
    {
        return self::list(command: $command, reply: $reply, expected: ReplyShape::List);
    }

    /** @return list<string> */
    public static function strings(string $command, mixed $reply): array
    {
        $list = self::list(command: $command, reply: $reply, expected: ReplyShape::Strings);

        foreach ($list as $item) {
            if (!is_string($item)) {
                self::unexpected(command: $command, expected: ReplyShape::Strings, reply: $reply);
            }
        }

        /** @var list<string> $list PHPStan and Psalm do not narrow a list that a loop checked element by element; one that is not a string threw above (E-077). */
        return $list;
    }

    /** @return list<?string> */
    public static function nullableStrings(string $command, mixed $reply): array
    {
        $list = self::list(command: $command, reply: $reply, expected: ReplyShape::NullableStrings);

        foreach ($list as $item) {
            if ($item !== null && !is_string($item)) {
                self::unexpected(command: $command, expected: ReplyShape::NullableStrings, reply: $reply);
            }
        }

        /** @var list<?string> $list PHPStan and Psalm do not narrow a list that a loop checked element by element; one that is neither nil nor a string threw above (E-077). */
        return $list;
    }

    /** @return list<int> */
    public static function integers(string $command, mixed $reply): array
    {
        $list = self::list(command: $command, reply: $reply, expected: ReplyShape::Integers);

        foreach ($list as $item) {
            if (!is_int($item)) {
                self::unexpected(command: $command, expected: ReplyShape::Integers, reply: $reply);
            }
        }

        /** @var list<int> $list PHPStan and Psalm do not narrow a list that a loop checked element by element; one that is not an integer threw above (E-077). */
        return $list;
    }

    /** @return array<array-key, string> the pairs of a flat field, value list */
    public static function map(string $command, mixed $reply): array
    {
        $map = [];

        foreach (self::pairs($command, $reply) as [$field, $value]) {
            $map[$field] = $value;
        }

        return $map;
    }

    /** @return array<array-key, float> member => score, from a flat member, score list */
    public static function scores(string $command, mixed $reply): array
    {
        $scores = [];

        foreach (self::pairs($command, $reply) as [$member, $score]) {
            $scores[$member] = self::float($command, $score);
        }

        return $scores;
    }

    /** @return array<string, array<array-key, string>> id => fields */
    public static function entries(string $command, mixed $reply): array
    {
        $entries = [];

        foreach (self::list(command: $command, reply: $reply, expected: ReplyShape::StreamEntries) as $entry) {
            if (!is_array($entry) || !array_is_list($entry) || count($entry) !== 2 || !is_string($entry[0])) {
                self::unexpected(command: $command, expected: ReplyShape::StreamEntries, reply: $reply);
            }

            // An entry deleted while pending comes back with nil fields.
            $entries[$entry[0]] = $entry[1] === null ? [] : self::map($command, $entry[1]);
        }

        /** @var array<string, array<array-key, string>> $entries PHPStan and Psalm type a key from a checked string as array-key; each entry's id is a string by the check above (E-077). */
        return $entries;
    }

    /** @return list<array{string, array<string, array<array-key, string>>}> each stream, as named on the wire, and its entries */
    public static function streams(string $command, mixed $reply): array
    {
        if ($reply === null) {
            return [];
        }

        $streams = [];

        foreach (self::list(command: $command, reply: $reply, expected: ReplyShape::Streams) as $stream) {
            if (!is_array($stream) || !array_is_list($stream) || count($stream) !== 2 || !is_string($stream[0])) {
                self::unexpected(command: $command, expected: ReplyShape::Streams, reply: $reply);
            }

            $streams[] = [$stream[0], self::entries($command, $stream[1])];
        }

        return $streams;
    }

    /** @return array{string, list<string>} the next cursor, "0" at the end, and the page */
    public static function scanPage(string $command, mixed $reply): array
    {
        $page = self::list(command: $command, reply: $reply, expected: ReplyShape::CursorAndPage);

        if (count($page) !== 2 || !is_string($page[0]) || !ctype_digit($page[0])) {
            self::unexpected(command: $command, expected: ReplyShape::CursorAndPage, reply: $reply);
        }

        return [$page[0], self::strings($command, $page[1])];
    }

    /** @return list<PendingEntry> */
    public static function pending(string $command, mixed $reply): array
    {
        $entries = [];

        foreach (self::list(command: $command, reply: $reply, expected: ReplyShape::PendingEntries) as $line) {
            if (!is_array($line) || !array_is_list($line) || count($line) !== 4 || !is_string($line[0]) || !is_string($line[1]) || !is_int($line[2]) || !is_int($line[3])) {
                self::unexpected(command: $command, expected: ReplyShape::PendingEntries, reply: $reply);
            }

            $entries[] = new PendingEntry(id: $line[0], consumer: $line[1], idleMs: $line[2], deliveries: $line[3]);
        }

        return $entries;
    }

    public static function streamInfo(string $command, mixed $reply): StreamInfo
    {
        $fields = self::list(command: $command, reply: $reply, expected: ReplyShape::StreamFields);

        return new StreamInfo(
            length: self::integer($command, self::field($fields, 'length')),
            groups: self::integer($command, self::field($fields, 'groups')),
            lastGeneratedId: self::string($command, self::field($fields, 'last-generated-id')),
            firstEntryId: self::entryId($command, self::field($fields, 'first-entry')),
            lastEntryId: self::entryId($command, self::field($fields, 'last-entry')),
        );
    }

    /** @return array<string, string> field => value of every section */
    public static function info(string $command, mixed $reply): array
    {
        $info = [];

        $lines = preg_split('/\R/', self::string($command, $reply));

        foreach ($lines === false ? [] : $lines as $line) {
            $colon = strpos($line, ':');

            // Every line is "field:value" but the section headings ("# Server"), which have no colon.
            if ($colon !== false) {
                $info[substr(string: $line, offset: 0, length: $colon)] = substr($line, $colon + 1);
            }
        }

        return $info;
    }

    /** @return array{int, int} */
    public static function time(string $command, mixed $reply): array
    {
        $time = self::strings($command, $reply);

        if (count($time) !== 2 || !ctype_digit($time[0]) || !ctype_digit($time[1])) {
            self::unexpected(command: $command, expected: ReplyShape::SecondsAndMicroseconds, reply: $reply);
        }

        return [(int) $time[0], (int) $time[1]];
    }

    // ── Shapes ───────────────────────────────────────────────────────────

    /** @return list<mixed> */
    private static function list(string $command, mixed $reply, ReplyShape $expected): array
    {
        return is_array($reply) && array_is_list($reply) ? $reply : self::unexpected(command: $command, expected: $expected, reply: $reply);
    }

    /** @return list<array{string, string}> */
    private static function pairs(string $command, mixed $reply): array
    {
        $flat = self::strings($command, $reply);

        if (count($flat) % 2 !== 0) {
            self::unexpected(command: $command, expected: ReplyShape::Pairs, reply: $reply);
        }

        $pairs = [];

        for ($i = 0, $n = count($flat); $i < $n; $i += 2) {
            $pairs[] = [$flat[$i], $flat[$i + 1]];
        }

        return $pairs;
    }

    /**
     * The value after `$name` in a flat field, value list; null when the
     * field is missing.
     *
     * @param list<mixed> $fields
     */
    private static function field(array $fields, string $name): mixed
    {
        for ($i = 0, $n = count($fields); $i + 1 < $n; $i += 2) {
            if ($fields[$i] === $name) {
                return $fields[$i + 1];
            }
        }

        return null;
    }

    private static function entryId(string $command, mixed $entry): ?string
    {
        if ($entry === null) {
            return null;
        }

        return self::string($command, is_array($entry) && array_key_exists(0, $entry) ? $entry[0] : null);
    }

    private static function unexpected(string $command, ReplyShape $expected, mixed $reply): never
    {
        throw UnexpectedKeyValueReplyException::forCommand(command: $command, expected: $expected, reply: $reply);
    }
}
