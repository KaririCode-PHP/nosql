# Error codes

## Errors

Each code of block 6200–6399 (prefix NS) has its own final class on a
kariricode/exception family base, built only by its named constructors,
one per rule; every exception implements `NoSqlException` and carries its
`NoSqlCode` in `$errorCode` ([ADR-006](../adr/ADR-006-coded-exceptions.md),
[ADR-022](../adr/ADR-022-one-class-per-failure.md)). The interfaces
`ConnectionException`, `CommandFailedException`, `ArgumentException`,
`TransactionException`, `OperationTimedOutException`,
`UnexpectedReplyException` and `ConfigurationException` take the failures
of their codes, so one `catch` still takes them all.

| Code | Class | Interface | Family | Named constructors |
|---|---|---|---|---|
| 6200 | `ConnectionFailedException` | `ConnectionException` | Runtime | `toKeyValueStore()`, `toSearchCluster()`, `searchUnreachable()`, `searchNotSent()`, `credentialsRefused()`, `toDocumentStore()`, `documentUnreachable()` |
| 6201 | `ConnectionLostException` | `ConnectionException` | Runtime | `whileRunning()`, `searchWrite()`, `documentCommand()` |
| 6202 | `MasterNotResolvedException` | `ConnectionException` | Runtime | `bySentinels()` |
| 6220 | `DocumentCommandFailedException` | `CommandFailedException` | Runtime | `serverError()`, `driverError()` |
| 6221 | `DuplicateKeyException` | — | Conflict | `forCommand()` |
| 6222 | `WriteConcernException` | — | Runtime | `forCommand()` |
| 6223 | `BulkWriteFailedException` | — | Runtime | `forFailures()` |
| 6224 | `DocumentTimedOutException` | `OperationTimedOutException` | DeadlineExceeded | `forCommand()` |
| 6225 | `TransactionCommitUnknownException` | `TransactionException` | Runtime | `afterRetries()` |
| 6226 | `InvalidDocumentArgumentException` | `ArgumentException` | Validation | `timeLimitBelowOneMillisecond()`, `negativeLimitOrSkip()`, `emptyHint()`, `indexName()`, `negativeExpiry()`, `noDocuments()`, `pipelineNotStages()`, `afterOrUpsertOnDelete()`, `indexWithoutKeys()`, `indexNotDroppable()`, `commandWithoutName()`, `nestedTransaction()`, `noBulkOperations()`, `notABulkOperation()`, `notAStream()`, `collectionName()`, `fieldPath()`, `bucketName()`, `refusedByLibrary()` |
| 6227 | `FileNotFoundException` | — | NotFound | `inBucket()` |
| 6228 | `UnexpectedDocumentReplyException` | `UnexpectedReplyException` | Runtime | `forCommand()` |
| 6260 | `KeyValueCommandFailedException` | `CommandFailedException` | Runtime | `errorReply()` |
| 6261 | `UnexpectedKeyValueReplyException` | `UnexpectedReplyException` | Runtime | `forCommand()` |
| 6262 | `TransactionFailedException` | `TransactionException` | Runtime | `queuedCommandFailed()` |
| 6263 | `TransactionAbortedException` | `TransactionException` | Runtime | `watchedKeyChanged()` |
| 6264 | `InvalidCommandArgumentException` | `ArgumentException` | Validation | `negativeMaxLength()`, `countBelowOne()`, `negativeBlock()`, `negativeOffset()`, `commandName()`, `argumentsNotAList()`, `notANumber()`, `unsupportedArgument()`, `negativeMinIdleTime()`, `scriptSha1()`, `infoSection()`, `emptyTransaction()`, `negativeTimeout()`, `noKeys()`, `noFields()`, `noValues()`, `noMembers()`, `noIds()`, `noSha1s()`, `noPairs()`, `noStreams()`, `weightPerKey()`, `ttlBelowOneSecond()`, `scoreBound()` |
| 6265 | `RefusedUnderPrefixException` | `ArgumentException` | Validation | `forCommand()` |
| 6300 | `SearchRequestFailedException` | `CommandFailedException` | Runtime | `serverError()`, `partialAnswer()` |
| 6301 | `VersionConflictException` | — | Conflict | `forRequest()` |
| 6302 | `SearchBulkFailedException` | — | Runtime | `forFailures()` |
| 6303 | `SearchTimedOutException` | `OperationTimedOutException` | DeadlineExceeded | `forRequest()` |
| 6304 | `RejectedException` | — | ResourceExhausted | `forRequest()` |
| 6305 | `IndexNotFoundException` | — | NotFound | `forRequest()` |
| 6306 | `InvalidSearchArgumentException` | `ArgumentException` | Validation | `refusedByTransport()`, `seqNoWithoutPrimaryTerm()`, `invalidSeqNoOrPrimaryTerm()`, `requestMethod()`, `requestPath()`, `requestContentType()`, `requestOperation()`, `safeOnlyForPost()`, `queryParameterNotString()`, `indexName()`, `documentId()`, `target()`, `noIds()`, `noBulkActions()`, `notABulkAction()`, `bodyNotAnObject()`, `bodyNotEncodable()`, `pageSize()`, `emptyQuery()`, `noAliasActions()`, `notAnAliasAction()`, `docAsUpsertOutsideUpdate()`, `sequenceNumberOnCreate()`, `documentNotAnObject()` |
| 6307 | `UnexpectedSearchReplyException` | `UnexpectedReplyException` | Runtime | `forRequest()`, `atField()` |
| 6370 | `InvalidOptionException` | `ConfigurationException` | Configuration | `noSentinels()`, `sentinelAddress()`, `sentinelService()`, `sentinelUsername()`, `usernameWithoutPassword()`, `connectionName()`, `unacknowledgedWrite()`, `writeConcernTag()`, `negativeWriteTimeout()`, `connectionStringRefused()`, `tlsCaFile()`, `noDocumentHosts()`, `documentHost()`, `oneHostForSrvOrDirect()`, `directConnectionWithSrv()`, `databaseName()`, `authSource()`, `replicaSet()`, `documentUsername()`, `appName()`, `secondsNotPositive()`, `noSearchHosts()`, `credentialsOverHttp()`, `searchHostUrl()`, `searchHostName()`, `apiKeyWithUsername()`, `searchUsername()`, `passwordWithoutUsername()`, `apiKeyEncoding()`, `keyValueHost()`, `port()`, `negativeDatabase()`, `keyValueUsername()`, `connectionNames()`, `keyPrefix()` |
| 6371 | `DriverUnavailableException` | `ConfigurationException` | Configuration | `phpRedis()`, `predis()`, `mongoDb()` |
| 6372 | `ConnectionNotFoundException` | — | NotFound | `forName()` |
| 6373 | `WrongConnectionTypeException` | `ConfigurationException` | Configuration | `notAConnection()`, `notKeyValue()`, `notDocument()`, `notSearch()` |

Messages never hold values, keys, documents or credentials. The driver's
exception is always the previous one. An error reply is named by its kind
(`$e->kind`, such as `WRONGTYPE`), a MongoDB error by its code and name
(`$e->serverCode`, `$e->codeName`), a search error by its status and type
(`$e->serverCode`, `$e->errorType`); the server's text can repeat keys, ids
and arguments, so it is only in `$e->reply`. An unexpected reply keeps the
shape it should have had as a `ReplyShape` in `$e->expected`. What else
varies is typed data on the failure: `$command`, `$option`, `$endpoint`,
`$result` and `$failures` of a bulk request, `$retryAfterSeconds` of a
rejected one.
