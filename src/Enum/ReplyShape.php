<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Enum;

// ── Enum: ReplyShape ─────────────────────────────────────────────────
// The shape a reply should have had, as a failure names it.
// ─────────────────────────────────────────────────────────────────────

/**
 * The shape a reply of the key-value store, of MongoDB or of the search
 * cluster should have had, when it had another: an unexpected reply names
 * it in its message and keeps it as `$expected`, so a handler can tell the
 * shapes apart without reading text (KaririCode Specification 4.8.1 §8.4).
 *
 * Pure, not backed: no protocol or store reads these values (E-003).
 *
 * Preconditions: none; the cases are constants.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
 * use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
 * use KaririCode\NoSql\Exception\UnexpectedKeyValueReplyException;
 *
 * // stands in for a Redis server: it answers as Redis would
 * $server = new class implements RedisConnection {
 *     public function connect(): void {}
 *     public function disconnect(): void {}
 *     public function isConnected(): bool { return true; }
 *     public function ping(): bool { return true; }
 *
 *     public function execute(string $command, array $arguments): array|string|int|bool|null
 *     {
 *         return 'not a list';
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * try {
 *     $redis->hMGet('user:1', 'name');
 * } catch (UnexpectedKeyValueReplyException $e) {
 *     $refused = $e->expected;
 * }
 * assert(isset($refused));
 * assert($refused !== null && $refused->label() !== '');
 * ```
 *
 * References: ADR-012; ADR-014; ADR-020; ADR-022.
 *
 * @api
 */
enum ReplyShape
{
    case RedisReply;
    case Integer;
    case ZeroOrOne;
    case StatusOk;
    case StatusQueued;
    case String;
    case NullableString;
    case NullableInteger;
    case Number;
    case List;
    case Strings;
    case NullableStrings;
    case Integers;
    case Pairs;
    case StreamEntries;
    case Streams;
    case StreamFields;
    case PendingEntries;
    case CursorAndPage;
    case SecondsAndMicroseconds;
    case OneValuePerField;
    case ScriptSha1;
    case KeyAndElement;
    case KeyUnderPrefix;
    case Document;
    case WorkResult;
    case TextBody;
    case HttpStatus;
    case WithinSizeLimit;
    case JsonObject;
    case Boolean;
    case Object;
    case Objects;
    case IndexMappings;
    case KnownResult;

    /** The shape in words, as the message of an unexpected reply writes it. */
    public function label(): string
    {
        return match ($this) {
            self::RedisReply => 'a Redis reply',
            self::Integer => 'an integer',
            self::ZeroOrOne => 'the integer 0 or 1',
            self::StatusOk => 'the status OK',
            self::StatusQueued => 'the status QUEUED',
            self::String => 'a string',
            self::NullableString => 'a string or nil',
            self::NullableInteger => 'an integer or nil',
            self::Number => 'a number',
            self::List => 'a list',
            self::Strings => 'a list of strings',
            self::NullableStrings => 'a list of strings and nils',
            self::Integers => 'a list of integers',
            self::Pairs => 'a list of pairs',
            self::StreamEntries => 'a list of stream entries',
            self::Streams => 'a list of streams',
            self::StreamFields => 'the fields of a stream',
            self::PendingEntries => 'a list of pending entries',
            self::CursorAndPage => 'a cursor and a page',
            self::SecondsAndMicroseconds => 'seconds and microseconds',
            self::OneValuePerField => 'one value per field',
            self::ScriptSha1 => 'a SHA1 of 40 hexadecimal digits',
            self::KeyAndElement => 'a key and an element',
            self::KeyUnderPrefix => 'a key under the client\'s prefix',
            self::Document => 'a document',
            self::WorkResult => 'the result of the work',
            self::TextBody => 'a body of text',
            self::HttpStatus => 'an HTTP status',
            self::WithinSizeLimit => 'an answer within the size limit of the transport',
            self::JsonObject => 'a JSON object',
            self::Boolean => 'a boolean',
            self::Object => 'an object',
            self::Objects => 'a list of objects',
            self::IndexMappings => 'the mappings of one index',
            self::KnownResult => 'a known result',
        };
    }
}
