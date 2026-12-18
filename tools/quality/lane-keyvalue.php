<?php

declare(strict_types=1);

/*
 * The workload of the lane nosql-keyvalue, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): an application asks the key-value
 * store a few commands on each request it serves. Devkit passes the number
 * of passes in $argv[1] and counts the instructions of one steady pass. A
 * pass serves 100 requests under the key prefix "app:": each reads a
 * session (GET), counts a hit against a rate limit (INCR, then EXPIRE on the
 * first hit), reads a profile hash of 8 fields (HGETALL), checks 3 flags
 * (EXISTS), reads the first 10 of a ranking with their scores
 * (ZRANGE ... WITHSCORES) and writes a cache entry with a TTL (SET ... EX).
 * The connection answers from memory, as a store would, so the lane counts
 * the client: building each command, prefixing its keys and reading each
 * reply into its type. A run whose totals differ from the expected ones
 * fails.
 */

namespace KaririCode\NoSql\Tools\Quality;

use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to
// the commands, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_REQUESTS = 100;

/** A store that answers each command from memory, as Redis would. */
final class MemoryConnection implements RedisConnection
{
    public int $commands = 0;

    /** @var array<string, int> */
    private array $counters = [];

    public function connect(): void {}

    public function disconnect(): void {}

    public function isConnected(): bool
    {
        return true;
    }

    public function ping(): bool
    {
        return true;
    }

    public function execute(string $command, array $arguments): bool|int|string|array|null
    {
        ++$this->commands;

        return match ($command) {
            'GET' => 'session-payload-of-a-signed-in-user',
            'INCR' => $this->counters[$arguments[0]] = ($this->counters[$arguments[0]] ?? 0) + 1,
            'EXPIRE' => 1,
            'HGETALL' => ['id', '42', 'name', 'Ana', 'email', 'ana@example.com', 'plan', 'pro', 'locale', 'pt-BR', 'tz', 'America/Fortaleza', 'theme', 'dark', 'since', '2024-01-01'],
            'EXISTS' => 2,
            'ZRANGE' => ['p1', '99', 'p2', '97.5', 'p3', '96', 'p4', '90', 'p5', '88', 'p6', '80', 'p7', '77', 'p8', '70', 'p9', '64', 'p10', '61'],
            'SET' => 'OK',
            default => null,
        };
    }
}

$passes = max(1, (int) ($argv[1] ?? 1));
$connection = new MemoryConnection();
$client = new RedisKeyValueClient(connection: $connection, prefix: 'app:');
$fields = 0;
$scores = 0;

for ($pass = 0; $pass < $passes; ++$pass) {
    $connection->commands = 0;
    $fields = 0;
    $scores = 0;

    for ($request = 0; $request < LANE_REQUESTS; ++$request) {
        $client->get('session:' . $request);

        if ($client->incr('rate:' . $request) === 1) {
            $client->expire('rate:' . $request, 60);
        }

        $fields += count($client->hGetAll('user:' . $request));
        $client->exists('flag:a', 'flag:b', 'flag:c');
        $scores += count($client->zRangeWithScores('ranking', 0, 9));
        $client->set('cache:' . $request, 'rendered', ttl: 300);
    }
}

// INCR is 1 only on the first pass, so EXPIRE runs then and not after.
$expected = $passes === 1 ? LANE_REQUESTS * 7 : LANE_REQUESTS * 6;

if ($connection->commands !== $expected || $fields !== LANE_REQUESTS * 8 || $scores !== LANE_REQUESTS * 10) {
    fwrite(STDERR, "nosql-keyvalue: {$connection->commands} commands, {$fields} fields, {$scores} scores\n");

    exit(1);
}
