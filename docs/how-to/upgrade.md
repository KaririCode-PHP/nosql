# Upgrade NoSQL

## Upgrading from 5.x

6.0.0 gives each failure its own final class (ADR-022). The codes keep
their values.

| 5.x | 6.0 |
|---|---|
| `ConnectionException::connectionFailed()`, `searchConnectionFailed()`, `searchUnreachable()`, `searchRefused()`, `documentConnectionFailed()`, `documentUnreachable()` | `ConnectionFailedException::toKeyValueStore()`, `toSearchCluster()`, `searchUnreachable()`, `credentialsRefused()`, `toDocumentStore()`, `documentUnreachable()` |
| `ConnectionException::connectionLost()`, `searchConnectionLost()`, `documentConnectionLost()` | `ConnectionLostException::whileRunning()`, `searchWrite()`, `documentCommand()` |
| `ConnectionException::masterNotResolved()` | `MasterNotResolvedException::bySentinels()` |
| `CommandFailedException::forReply()` | `KeyValueCommandFailedException::errorReply()`, with `$kind` |
| `CommandFailedException::forServerError()`, `forDriverError()` | `DocumentCommandFailedException::serverError()`, `driverError()`, with `$codeName` |
| `CommandFailedException::forSearchError()` | `SearchRequestFailedException::serverError()` |
| `ArgumentException::invalid($command, $rule)` | the 24 rules of `InvalidCommandArgumentException`, such as `noKeys($command)` |
| `ArgumentException::invalidDocument($command, $rule)` | the 19 rules of `InvalidDocumentArgumentException`, such as `collectionName($command)` |
| `ArgumentException::invalidSearch($command, $rule)` | the 24 rules of `InvalidSearchArgumentException`, such as `indexName($command)` |
| `ArgumentException::refusedUnderPrefix()` | `RefusedUnderPrefixException::forCommand()` |
| `ConfigurationException::invalidOption($option, $rule)` | the 33 rules of `InvalidOptionException`, such as `port()` |
| `ConfigurationException::driverUnavailable($driver, $requirement)` | `DriverUnavailableException::phpRedis()`, `predis()`, `mongoDb()` |
| `ConfigurationException::wrongConnectionType($name, $expected, $actual)` | `WrongConnectionTypeException::notAConnection()`, `notKeyValue()`, `notDocument()`, `notSearch()` |
| `UnexpectedReplyException::forCommand()`, `forDocument()`, `forSearch()` | `UnexpectedKeyValueReplyException::forCommand()`, `UnexpectedDocumentReplyException::forCommand()`, `UnexpectedSearchReplyException::forRequest()` and `atField()`, with a `ReplyShape` |
| `OperationTimedOutException::forCommand()`, `forSearch()` | `DocumentTimedOutException::forCommand()`, `SearchTimedOutException::forRequest()` |
| `TransactionException::commitUnknown()`, `commandFailed()`, `aborted()` | `TransactionCommitUnknownException::afterRetries()`, `TransactionFailedException::queuedCommandFailed()`, `TransactionAbortedException::watchedKeyChanged()` |

- The interfaces keep the 5.x names, so a `catch` of them keeps working;
  `CommandFailedException` still exposes `$command` and `$reply`, and
  `OperationTimedOutException` `$command`. Read `$serverCode` and
  `$errorType` on the classes.
- An unexpected reply (6228, 6261, 6307) is a Runtime failure, no longer a
  Protocol one: a `catch` of `KaririCode\Contract\Exception\Protocol` no
  longer takes it.
