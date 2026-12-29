<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Support;

use Closure;
use PHPUnit\Framework\Assert;
use Throwable;

/**
 * The traces of a failure with the arguments of the calls. PHP leaves the
 * arguments out where zend.exception_ignore_args is on, as in the php.ini
 * for production: a test that relied on the setting would pass there
 * whatever the traces hold.
 */
final class Trace
{
    /** What the operation throws, its traces with arguments, as without a php.ini. */
    public static function failureOf(Closure $operation): Throwable
    {
        $ignored = ini_set('zend.exception_ignore_args', '0');

        try {
            $operation();
        } catch (Throwable $failure) {
            return $failure;
        } finally {
            ini_set('zend.exception_ignore_args', (string) $ignored);
        }

        Assert::fail('The operation threw nothing.');
    }

    /** The calls of the package, and those of PHP's functions in it, in the traces of the failure and its causes, with whole strings and the elements of arrays, as error trackers show them. */
    public static function ofPackage(Throwable $failure): string
    {
        $calls = '';

        for ($cause = $failure; $cause !== null; $cause = $cause->getPrevious()) {
            foreach ($cause->getTrace() as $frame) {
                $class = $frame['class'] ?? '';

                $function = $class === '' && str_starts_with($frame['file'] ?? '', dirname(__DIR__, 2) . '/src/');

                if ($function || (str_starts_with($class, 'KaririCode\NoSql\\') && !str_starts_with($class, 'KaririCode\NoSql\Tests\\'))) {
                    $calls .= $class . '::' . $frame['function'] . '(' . implode(', ', array_map(self::describe(...), $frame['args'] ?? [])) . ")\n";
                }
            }
        }

        return $calls;
    }

    private static function describe(mixed $argument): string
    {
        return match (true) {
            is_object($argument) => $argument::class,
            is_array($argument) => '[' . implode(', ', array_map(self::describe(...), $argument)) . ']',
            default => var_export($argument, true),
        };
    }
}
