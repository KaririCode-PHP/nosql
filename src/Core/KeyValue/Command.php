<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\KeyValue;

use KaririCode\NoSql\Exception\ArgumentException;

// ── KeyValue: Command ────────────────────────────────────────────────
// One command of the Redis protocol, with its keys marked.
// ─────────────────────────────────────────────────────────────────────

/**
 * A command name and its arguments in protocol order, for
 * KeyValueClient::transaction() and execute(). Keys are Key values, so
 * the client can prefix them; strings go as they are, integers in
 * decimal, floats in their shortest exact form (`+inf` and `-inf` for
 * the infinities). A subcommand is an argument: `XGROUP` with `CREATE`
 * first. NaN is refused here, because Redis has no NaN and would answer
 * with an error after the other commands of a transaction ran.
 *
 * Preconditions: the name starts with a letter and holds letters,
 * digits, `_` or `-`; arguments are a list of strings, integers, floats
 * and Key values.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $redis->transaction(
 *         new Command('INCR', [new Key('visits')]),
 *         new Command('EXPIRE', [new Key('visits'), 3600]),
 *     );
 *
 * References: ADR-016; Redis protocol specification, "Sending commands".
 *
 * @api
 */
final readonly class Command
{
    /**
     * @param list<float|int|string|Key> $arguments
     *
     * @throws ArgumentException for a malformed name, an argument of another type, or NaN
     */
    public function __construct(public string $name, public array $arguments = [])
    {
        if (preg_match('/\A[A-Za-z][A-Za-z0-9_-]*\z/', $name) !== 1) {
            throw ArgumentException::invalid('Command', 'the name must start with a letter and hold only letters, digits, "_" or "-".');
        }

        // Checked at run time: a Command is often built from data the
        // static types never saw (configuration, a queue message).
        if (!array_is_list($arguments)) {
            throw ArgumentException::invalid($name, 'the arguments must be a list, in protocol order.');
        }

        foreach ($arguments as $argument) {
            self::check($name, $argument);
        }
    }

    private static function check(string $name, mixed $argument): void
    {
        if (is_float($argument) && is_nan($argument)) {
            throw ArgumentException::invalid($name, 'NaN is not a number Redis accepts.');
        }

        if (!is_string($argument) && !is_int($argument) && !is_float($argument) && !$argument instanceof Key) {
            throw ArgumentException::invalid($name, 'an argument must be a string, an integer, a float or a Key; got ' . get_debug_type($argument) . '.');
        }
    }
}
