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

`CommandFailed` adds the exception. Events name the command, never its
keys or values. MongoDocumentClient, GridFsBucket and RestSearchClient
take the same dispatcher (`events:`) and report one event per
operation, named after it (`insertOne`, `find`, `upload`, `search`,
`bulk`; a scan's later pages are `scroll`), never with its filter,
query, ids or documents.
