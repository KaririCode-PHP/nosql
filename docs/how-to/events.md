# Operation events

## Events

```php
// illustrative — needs a Redis server
use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
use KaririCode\NoSql\Event\CommandExecuted;

$redis = new RedisKeyValueClient($connection, prefix: 'shop:', events: $dispatcher);

$listeners->listen(CommandExecuted::class, static function (CommandExecuted $event) use ($logger): void {
    if ($event->durationMs > 50.0) {
        $logger->warning('Slow Redis command.', ['command' => $event->command, 'ms' => $event->durationMs]);
    }
});
```

`CommandFailed` adds the exception: its message and code hold no data, but
its `$reply` and its previous exception carry the server's text, which can
quote keys and values, so do not log the whole object. The other fields
name the command, never its keys or values. MongoDocumentClient, GridFsBucket and RestSearchClient
take the same dispatcher (`events:`) and report one event per
operation, named after it (`insertOne`, `find`, `upload`, `search`,
`bulk`; a scan's later pages are `scroll`), never with its filter,
query, ids or documents.

An exception that a listener throws reaches your code, as PSR-14 says,
although the command has run. Inside `transaction()` of the Redis client,
before EXEC, the client sends DISCARD first, so nothing of the transaction
runs and the connection can be used again.
