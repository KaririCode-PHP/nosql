<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: InvalidCommandArgumentException ───────────────────────
// A key-value argument a command cannot take (code 6264).
// ─────────────────────────────────────────────────────────────────────

/**
 * An argument a Redis command cannot take, caught before it is sent.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Validation failure, code NS_6264
 * (NoSqlCode::InvalidArgument). Its private constructor fixes the code;
 * each named constructor states one rule. It implements ArgumentException,
 * so a catch of that name takes it with the other failures of its block.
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
 * use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
 * use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
 * use KaririCode\NoSql\Exception\InvalidCommandArgumentException;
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
 *         return 1;
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * try {
 *     $redis->setRange('note:1', -1, 'x');
 * } catch (InvalidCommandArgumentException $e) {
 *     $refused = $e->command;
 * }
 * assert(isset($refused));
 * assert($refused === 'SETRANGE');
 * ```
 *
 * References: ADR-002; ADR-014; KaririCode Specification 4.8.1 §8.4;
 * ADR-006, ADR-022.
 *
 * @api
 */
final class InvalidCommandArgumentException extends ValidationException implements ArgumentException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    /** The type of an argument the protocol cannot carry, as get_debug_type() names it; empty for the other rules. */
    public private(set) string $type = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: NoSqlCode::InvalidArgument, message: $message);
    }

    public static function negativeMaxLength(): self
    {
        $failure = new self('MAXLEN: the maximum length must not be negative.');
        $failure->command = 'MAXLEN';

        return $failure;
    }

    public static function countBelowOne(string $command): self
    {
        $failure = new self($command . ': the count must be at least 1.');
        $failure->command = $command;

        return $failure;
    }

    public static function negativeBlock(string $command): self
    {
        $failure = new self($command . ': the time to block must not be negative.');
        $failure->command = $command;

        return $failure;
    }

    public static function negativeOffset(string $command): self
    {
        $failure = new self($command . ': the offset must not be negative.');
        $failure->command = $command;

        return $failure;
    }

    public static function commandName(): self
    {
        $failure = new self('Command: the name must start with a letter and hold only letters, digits, "_" or "-".');
        $failure->command = 'Command';

        return $failure;
    }

    public static function argumentsNotAList(string $command): self
    {
        $failure = new self($command . ': the arguments must be a list, in protocol order.');
        $failure->command = $command;

        return $failure;
    }

    public static function notANumber(string $command): self
    {
        $failure = new self($command . ': NaN is not a number Redis accepts.');
        $failure->command = $command;

        return $failure;
    }

    public static function unsupportedArgument(string $command, string $type): self
    {
        $failure = new self($command . ': an argument must be a string, an integer, a float or a Key; got ' . $type . '.');
        $failure->command = $command;
        $failure->type = $type;

        return $failure;
    }

    public static function negativeMinIdleTime(): self
    {
        $failure = new self('XCLAIM: the minimum idle time must not be negative.');
        $failure->command = 'XCLAIM';

        return $failure;
    }

    public static function scriptSha1(): self
    {
        $failure = new self('EVALSHA: the script id must be a SHA1 of 40 hexadecimal digits.');
        $failure->command = 'EVALSHA';

        return $failure;
    }

    public static function infoSection(): self
    {
        $failure = new self('INFO: the section name must hold only letters, digits and "_".');
        $failure->command = 'INFO';

        return $failure;
    }

    public static function emptyTransaction(): self
    {
        $failure = new self('MULTI: a transaction needs at least one command.');
        $failure->command = 'MULTI';

        return $failure;
    }

    public static function negativeTimeout(string $command): self
    {
        $failure = new self($command . ': the timeout must be 0 or more seconds.');
        $failure->command = $command;

        return $failure;
    }

    public static function noKeys(string $command): self
    {
        $failure = new self($command . ': at least one key is required.');
        $failure->command = $command;

        return $failure;
    }

    public static function noFields(string $command): self
    {
        $failure = new self($command . ': at least one field is required.');
        $failure->command = $command;

        return $failure;
    }

    public static function noValues(string $command): self
    {
        $failure = new self($command . ': at least one value is required.');
        $failure->command = $command;

        return $failure;
    }

    public static function noMembers(string $command): self
    {
        $failure = new self($command . ': at least one member is required.');
        $failure->command = $command;

        return $failure;
    }

    public static function noIds(string $command): self
    {
        $failure = new self($command . ': at least one id is required.');
        $failure->command = $command;

        return $failure;
    }

    public static function noSha1s(string $command): self
    {
        $failure = new self($command . ': at least one SHA1 is required.');
        $failure->command = $command;

        return $failure;
    }

    public static function noPairs(string $command): self
    {
        $failure = new self($command . ': at least one pair is required.');
        $failure->command = $command;

        return $failure;
    }

    public static function noStreams(string $command): self
    {
        $failure = new self($command . ': at least one stream is required.');
        $failure->command = $command;

        return $failure;
    }

    public static function weightPerKey(string $command): self
    {
        $failure = new self($command . ': give one weight per source key.');
        $failure->command = $command;

        return $failure;
    }

    public static function ttlBelowOneSecond(): self
    {
        $failure = new self('SET: the TTL must be at least 1 second.');
        $failure->command = 'SET';

        return $failure;
    }

    public static function scoreBound(string $command): self
    {
        $failure = new self($command . ': a score bound is -inf, +inf or a number, with "(" before it to exclude it.');
        $failure->command = $command;

        return $failure;
    }
}
