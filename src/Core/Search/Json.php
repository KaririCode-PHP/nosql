<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Search;

use JsonException;
use KaririCode\NoSql\Enum\ReplyShape;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\InvalidSearchArgumentException;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use KaririCode\NoSql\Exception\UnexpectedSearchReplyException;

// ── Search: Json ─────────────────────────────────────────────────────
// Bodies in, answers out: JSON objects as PHP arrays, both ways.
// ─────────────────────────────────────────────────────────────────────

/**
 * Encodes a body the client sends as a JSON object (an empty array
 * becomes `{}`, a list is refused, since a document, a query or a setting
 * is an object) and decodes an answer into a PHP array. A body PHP cannot
 * encode (invalid UTF-8, a resource, NaN) is ArgumentException (6306); an
 * answer of a success status that is not a JSON object is
 * UnexpectedReplyException (6307).
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     Json::object('search', ['query' => ['match_all' => (object) []]]); // '{"query":{"match_all":{}}}'
 *
 * References: ADR-020; RFC 8259.
 *
 * @internal
 */
final class Json
{
    private const int FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    /**
     * @param array<array-key, mixed> $body
     */
    public static function object(string $command, array $body): string
    {
        if ($body !== [] && array_is_list($body)) {
            throw InvalidSearchArgumentException::bodyNotAnObject($command);
        }

        try {
            return $body === [] ? '{}' : json_encode(value: $body, flags: self::FLAGS);
        } catch (JsonException $error) {
            throw InvalidSearchArgumentException::bodyNotEncodable(command: $command, previous: $error);
        }
    }

    /**
     * The answer of a success status as an array; empty for an empty body.
     *
     * @return array<array-key, mixed>
     */
    public static function answer(string $command, string $body): array
    {
        if ($body === '') {
            return [];
        }

        if (!str_starts_with(ltrim($body), '{')) {
            throw UnexpectedSearchReplyException::forRequest(command: $command, expected: ReplyShape::JsonObject, reply: $body);
        }

        try {
            // A body that opens with "{" and decodes is an object, so an array.
            return (array) json_decode(json: $body, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw UnexpectedSearchReplyException::forRequest(command: $command, expected: ReplyShape::JsonObject, reply: $body);
        }
    }

    /**
     * The answer of an error status, which may not be JSON (a proxy's page): empty when it is not.
     *
     * @return array<array-key, mixed>
     */
    public static function error(string $body): array
    {
        return self::arrayOrEmpty(json_decode(json: $body, associative: true));
    }

    /** @return array<array-key, mixed> */
    private static function arrayOrEmpty(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
