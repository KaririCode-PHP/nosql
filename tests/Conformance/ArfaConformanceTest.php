<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Conformance;

use JsonException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\DeadlineExceeded;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\ResourceExhausted;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\NoSql\Contract\Document\DocumentConnection;
use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
use KaririCode\NoSql\Contract\Search\SearchConnection;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\BulkWriteFailedException;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\ConfigurationException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\ConnectionNotFoundException;
use KaririCode\NoSql\Exception\DuplicateKeyException;
use KaririCode\NoSql\Exception\FileNotFoundException;
use KaririCode\NoSql\Exception\IndexNotFoundException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\Exception\OperationTimedOutException;
use KaririCode\NoSql\Exception\RejectedException;
use KaririCode\NoSql\Exception\SearchBulkFailedException;
use KaririCode\NoSql\Exception\TransactionException;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use KaririCode\NoSql\Exception\VersionConflictException;
use KaririCode\NoSql\Exception\WriteConcernException;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Executable checks of the ARFA 1.3 and Spec V4.3.3 rules the package
 * claims, so conformance is measured rather than asserted in prose.
 */
#[CoversNothing]
final class ArfaConformanceTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    private const string SOURCE_NAMESPACE = 'KaririCode\\NoSql\\';

    private const int ERROR_CODE_MIN = 6200;

    private const int ERROR_CODE_MAX = 6399;

    private const array FAMILIES = [Validation::class, NotFound::class, Configuration::class, Protocol::class, ContainerFailure::class, Conflict::class, DeadlineExceeded::class, ResourceExhausted::class, Runtime::class];

    /** The concrete exceptions of the package, each built by named constructors only. */
    /** One final class per code (ADR-022). */
    private const array EXCEPTIONS = [
        'BulkWriteFailedException', 'ConnectionFailedException', 'ConnectionLostException', 'ConnectionNotFoundException',
        'DocumentCommandFailedException', 'DocumentTimedOutException', 'DriverUnavailableException', 'DuplicateKeyException',
        'FileNotFoundException', 'IndexNotFoundException', 'InvalidCommandArgumentException', 'InvalidDocumentArgumentException',
        'InvalidOptionException', 'InvalidSearchArgumentException', 'KeyValueCommandFailedException', 'MasterNotResolvedException',
        'RefusedUnderPrefixException', 'RejectedException', 'SearchBulkFailedException', 'SearchRequestFailedException',
        'SearchTimedOutException', 'TransactionAbortedException', 'TransactionCommitUnknownException', 'TransactionFailedException',
        'UnexpectedDocumentReplyException', 'UnexpectedKeyValueReplyException', 'UnexpectedSearchReplyException',
        'VersionConflictException', 'WriteConcernException', 'WrongConnectionTypeException',
    ];

    /**
     * Spec V4.3.3 §12: services keep no mutable state, except the open
     * socket each driver keeps between commands (ADR-003), the MongoDB
     * client, which holds the driver's own pool (ADR-017), and the host
     * the search connection is on, with whether it answered (ADR-021).
     * The clients, the bucket, the registry and every value are immutable.
     */
    private const array MUTABLE_STATE = [
        'KaririCode\NoSql\Core\Driver\Document\MongoDbConnection::$client',
        'KaririCode\NoSql\Core\Driver\KeyValue\PhpRedisConnection::$redis',
        'KaririCode\NoSql\Core\Driver\KeyValue\PredisConnection::$client',
        'KaririCode\NoSql\Core\Driver\Search\HttpSearchConnection::$connected',
        'KaririCode\NoSql\Core\Driver\Search\HttpSearchConnection::$current',
    ];

    /** ARFA 1.3 E-003: each backed enum and the external contract that needs its values. */
    private const array BACKED_ENUMS = ['Enum/Aggregate.php', 'Enum/ListPosition.php', 'Enum/ReadConcern.php', 'Enum/ReadPreference.php', 'Enum/Refresh.php', 'Enum/WriteResult.php', 'Exception/NoSqlCode.php'];

    /** The enums no external contract reads: the client turns each case into the library's own value, or a failure names it. */
    private const array PURE_ENUMS = ['Enum/ReplyShape.php', 'Enum/ReturnDocument.php'];

    private const int MARKER_WIDTH = 72;

    private const array ADR_SECTIONS = [
        '## Status',
        '## Date',
        '## Context',
        '## Decision',
        '## Consequences',
        '## Alternatives Considered',
        '## References',
    ];

    /** Records written before Spec V4.3.3: the changelog's history of the earlier lines. */
    private const array HISTORICAL_RECORDS = ['CHANGELOG.md'];

    /** Comment criteria C2–C5 of Spec V4.3.3 §17; C1 is the summary sentence that opens the docblock. */
    private const array COMMENT_MARKERS = ['Preconditions:', 'Thread-safety:', 'Side effects:', 'Example', 'References:'];

    /** The eight gates of Spec V4.3.3 §29.1. */
    private const array QUALITY_GATES = ['test', 'test-conformance', 'phpstan', 'psalm', 'cs-check', 'complexity', 'mutation', 'security'];

    /** Values: commands and keys, connection settings, options, decoded replies, results and events. */
    private const array VALUE_TYPES = [
        'Event/CommandExecuted.php', 'Event/CommandFailed.php',
        'Core/KeyValue/Command.php', 'Core/KeyValue/Key.php',
        'ValueObject/AggregateOptions.php', 'ValueObject/BulkOperation.php', 'ValueObject/BulkWriteResult.php', 'ValueObject/Consumer.php',
        'ValueObject/DocumentConnectionParams.php', 'ValueObject/FindAndModifyOptions.php', 'ValueObject/FindOptions.php',
        'ValueObject/IndexOptions.php', 'ValueObject/KeyValueConnectionParams.php', 'ValueObject/Limit.php', 'ValueObject/PendingEntry.php',
        'ValueObject/PendingRange.php', 'ValueObject/SentinelConfig.php', 'ValueObject/StreamInfo.php', 'ValueObject/StreamReadOptions.php',
        'ValueObject/StreamTrim.php', 'ValueObject/UpdateResult.php', 'ValueObject/WriteConcern.php',
        'ValueObject/AliasAction.php', 'ValueObject/SearchBulkAction.php', 'ValueObject/SearchBulkResult.php', 'ValueObject/SearchConnectionParams.php',
        'ValueObject/SearchHit.php', 'ValueObject/SearchRequest.php', 'ValueObject/SearchResponse.php', 'ValueObject/SearchResult.php',
        'ValueObject/StoredDocument.php', 'ValueObject/WriteOptions.php',
    ];

    /**
     * Where each namespace from outside the package may be imported (§31):
     * kariricode/exception in the exceptions, Predis only in the driver
     * that adapts to it, the MongoDB library in the Document family,
     * kariricode/service-client only in the search connection and its
     * parameters, PSR-14 only where events are dispatched. phpredis lives in the
     * global namespace and is reached only by PhpRedisConnection (checked
     * separately).
     */
    private const array IMPORTS = [
        'KaririCode\\Exception' => ['Exception/'],
        'MongoDB' => ['Contract/Document/', 'Core/Document/', 'Core/Driver/Document/'],
        'Predis' => ['Core/Driver/KeyValue/PredisConnection.php'],
        'Psr\\EventDispatcher' => ['Core/KeyValue/RedisKeyValueClient.php', 'Core/Document/GridFsBucket.php', 'Core/Document/MongoDocumentClient.php', 'Core/Document/Operations.php', 'Core/Search/Operations.php', 'Core/Search/RestSearchClient.php'],
        'KaririCode\\ServiceClient' => ['Core/Driver/Search/HttpSearchConnection.php', 'ValueObject/SearchConnectionParams.php'],
    ];

    // ── Files ────────────────────────────────────────────────────────────

    #[Test]
    public function everySourceFileIsStrictAndDeclaresExactlyOneNamedType(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            self::assertStringStartsWith("<?php\n\ndeclare(strict_types=1);\n", $code, $relative);
            self::assertSame(1, self::namedTypeDeclarations($code), $relative);
            self::assertSame(basename($relative, '.php'), self::reflect($relative)->getShortName(), $relative);
        }
    }

    #[Test]
    public function docblocksMeetTheFiveCommentCriteria(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            $doc = (string) self::reflect($relative)->getDocComment();
            $summary = trim((string) preg_replace('#^/\*\*\s*\*\s*#', '', $doc));

            self::assertNotSame('', $doc, $relative . ': C1 role');
            self::assertDoesNotMatchRegularExpression('/^(Represents|This (class|interface|enum|trait)|Class|Interface)\b/', $summary, $relative . ': C1 states a role, not a restatement');

            foreach (self::COMMENT_MARKERS as $marker) {
                self::assertStringContainsString($marker, $doc, $relative);
            }

            self::assertDoesNotMatchRegularExpression('/@(package|author|license)\b/', $code, $relative);
        }
    }

    #[Test]
    public function sectionMarkersAreSeventyTwoColumnsWide(): void
    {
        foreach ([...self::sourceFiles(), ...self::phpFiles(self::ROOT . '/tests')] as $relative => $code) {
            foreach (explode("\n", $code) as $number => $line) {
                if (str_starts_with(ltrim($line), '// ─')) {
                    self::assertSame(self::MARKER_WIDTH, mb_strlen(ltrim($line)), sprintf('%s:%d', $relative, $number + 1));
                }
            }
        }
    }

    // ── Types ────────────────────────────────────────────────────────────

    #[Test]
    public function concreteClassesAreFinal(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            $type = self::reflect($relative);

            if ($type->isInterface() || $type->isEnum() || $type->isTrait() || $type->isAbstract()) {
                continue;
            }

            self::assertTrue($type->isFinal(), $relative);
        }
    }

    #[Test]
    public function valuesAreFinalReadonly(): void
    {
        foreach (self::VALUE_TYPES as $relative) {
            $type = self::reflect($relative);
            self::assertTrue($type->isFinal() && $type->isReadOnly(), $relative);
        }

        self::assertCount(32, self::VALUE_TYPES);
    }

    #[Test]
    public function readonlyClassesDeclareNoPropertyHooksPerErrataE040(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            $type = self::reflect($relative);

            if (!$type->isReadOnly()) {
                continue;
            }

            foreach ($type->getProperties() as $property) {
                self::assertFalse($property->hasHooks(), $relative . '::$' . $property->getName());
            }

            self::assertSame(1, self::countTokens($code, T_READONLY), $relative . ': readonly repeated inside a readonly class');
        }
    }

    #[Test]
    public function classConstantsAreTyped(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            foreach (self::reflect($relative)->getReflectionConstants() as $constant) {
                if ($constant->isEnumCase()) {
                    continue;
                }

                self::assertTrue($constant->hasType(), $relative . '::' . $constant->getName());
            }
        }
    }

    #[Test]
    public function inheritanceInsideThePackageIsAtMostTwoLevelsDeep(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            $depth = 1;

            for ($parent = self::reflect($relative)->getParentClass(); $parent !== false; $parent = $parent->getParentClass()) {
                if (str_starts_with($parent->getName(), self::SOURCE_NAMESPACE)) {
                    ++$depth;
                }
            }

            self::assertLessThanOrEqual(2, $depth, $relative);
        }
    }

    #[Test]
    public function noTypeKeepsMutableStaticState(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            foreach (self::reflect($relative)->getProperties() as $property) {
                self::assertFalse($property->isStatic(), $relative . '::$' . $property->getName());
            }

            self::assertSame(0, preg_match('/^\s*static \$/m', $code), $relative . ': static variable');
        }
    }

    #[Test]
    public function namesAndMethodsAvoidTheForbiddenPatterns(): void
    {
        $forbiddenMethods = ['toarray', 'fromarray', 'jsonserialize', 'tojson', '__get', '__set', '__isset', '__unset', '__call', '__callstatic'];

        foreach (self::sourceFiles() as $relative => $code) {
            $type = self::reflect($relative);
            self::assertDoesNotMatchRegularExpression('/(Interface|Manager|Helper|Util|Utils)\z/', $type->getShortName(), $relative);
            self::assertNotContains('JsonSerializable', $type->getInterfaceNames(), $relative);

            foreach ($type->getMethods() as $method) {
                self::assertNotContains(strtolower($method->getName()), $forbiddenMethods, $relative);
            }
        }
    }

    /**
     * Public data is read through properties: no public get method without
     * parameters and no set method with exactly one.
     */
    #[Test]
    public function publicMethodsAreNotAccessors(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            $type = self::reflect($relative);

            foreach ($type->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $type->getName()) {
                    continue;
                }

                $where = $relative . '::' . $method->getName();
                self::assertFalse(preg_match('/\Aget[A-Z]/', $method->getName()) === 1 && $method->getNumberOfParameters() === 0, $where . ': getter');
                self::assertFalse(preg_match('/\Aset[A-Z]/', $method->getName()) === 1 && $method->getNumberOfParameters() === 1, $where . ': setter');
            }
        }
    }

    /** A pattern anchors its end with `\z`: `$` also matches before a trailing newline. */
    #[Test]
    public function regexesAnchorTheEndWithBackslashZ(): void
    {
        $patterns = 0;

        foreach (self::sourceFiles() as $relative => $code) {
            foreach (PhpToken::tokenize($code) as $token) {
                // Whole patterns only; the fragments of a pattern built at run time are left out.
                if ($token->is(T_CONSTANT_ENCAPSED_STRING) && preg_match("#\\A'/.*/[a-z]*'\\z#s", $token->text) === 1) {
                    ++$patterns;
                    self::assertDoesNotMatchRegularExpression("#\\$/[a-z]*'\\z#", $token->text, $relative);
                }
            }
        }

        self::assertGreaterThan(0, $patterns);
    }

    #[Test]
    public function callSitesWithThreeOrMoreArgumentsNameThem(): void
    {
        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        $finder = new NodeFinder();
        $offenders = [];
        $checked = 0;

        foreach (self::sourceFiles() as $relative => $code) {
            foreach ($finder->findInstanceOf($parser->parse($code) ?? [], Node\Expr\CallLike::class) as $call) {
                if ($call->isFirstClassCallable() || count($call->getArgs()) < 3 || self::isExempt($call)) {
                    continue;
                }

                ++$checked;

                foreach ($call->getArgs() as $argument) {
                    if ($argument->name === null && !$argument->unpack) {
                        $offenders[] = sprintf('%s:%d', $relative, $call->getStartLine());

                        break;
                    }
                }
            }
        }

        self::assertGreaterThan(0, $checked);
        self::assertSame([], $offenders, 'Spec V4.3.3 §30: name the arguments of every call with three or more.');
    }

    #[Test]
    public function contractsAreInterfaces(): void
    {
        $checked = 0;

        foreach (self::sourceFiles() as $relative => $code) {
            if (str_starts_with($relative, 'Contract/')) {
                ++$checked;
                self::assertTrue(self::reflect($relative)->isInterface(), $relative);
            }
        }

        self::assertSame(16, $checked);
    }

    /** ARFA 1.3 E-003: a backed enum names the external contract that reads its values. */
    #[Test]
    public function enumsArePureUnlessAnExternalContractNeedsABackingType(): void
    {
        $checked = 0;

        foreach (self::sourceFiles() as $relative => $code) {
            $name = self::reflect($relative)->getName();

            if (enum_exists($name)) {
                ++$checked;
                $backed = in_array(needle: $relative, haystack: self::BACKED_ENUMS, strict: true);
                self::assertSame($backed, (new \ReflectionEnum($name))->isBacked(), $relative . ': E-003');

                if ($backed) {
                    self::assertStringContainsString('E-003', $code, $relative . ': the justification is written down');
                }
            }
        }

        self::assertSame(count(self::BACKED_ENUMS) + count(self::PURE_ENUMS), $checked);
    }

    #[Test]
    public function everyDirectoryIsANamespaceSegment(): void
    {
        foreach (['src', 'tests'] as $root) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(self::ROOT . '/' . $root, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST,
            );

            foreach ($iterator as $entry) {
                if ($entry instanceof \SplFileInfo && $entry->isDir()) {
                    self::assertMatchesRegularExpression('/\A[A-Z][A-Za-z0-9]*\z/', $entry->getFilename(), $entry->getPathname());
                }
            }
        }
    }

    // ── Errors ───────────────────────────────────────────────────────────

    #[Test]
    public function errorCodesAreUniqueAndInsideTheReservedBlock(): void
    {
        $codes = [];

        foreach (NoSqlCode::cases() as $case) {
            self::assertGreaterThanOrEqual(self::ERROR_CODE_MIN, $case->value);
            self::assertLessThanOrEqual(self::ERROR_CODE_MAX, $case->value);
            $codes[$case->value] = $case->name;
        }

        self::assertCount(30, $codes);
        self::assertSame('NS', NoSqlCode::prefix());
        self::assertSame([self::ERROR_CODE_MIN, self::ERROR_CODE_MAX], [NoSqlCode::block()->first, NoSqlCode::block()->last]);
    }

    #[Test]
    public function exceptionsAreBuiltOnlyByTheirNamedConstructors(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            foreach (self::EXCEPTIONS as $exception) {
                if ($relative === 'Exception/' . $exception . '.php') {
                    continue;
                }

                self::assertDoesNotMatchRegularExpression('/\bnew\s+' . $exception . '\s*\(/', $code, $relative . ' builds ' . $exception . ' directly');
            }

            self::assertDoesNotMatchRegularExpression('/\bthrow\s+new\s+\\?[A-Za-z]*(Exception|Error)\b/', $code, $relative . ': throws an uncoded exception');
        }
    }

    #[Test]
    public function everyConcreteExceptionBelongsToExactlyOneContractFamilyAndThePackage(): void
    {
        $checked = 0;

        foreach (self::sourceFiles() as $relative => $code) {
            $type = self::reflect($relative);

            if (!str_starts_with($relative, 'Exception/') || $type->isAbstract() || $type->isEnum() || $type->isInterface()) {
                continue;
            }

            ++$checked;
            $families = array_filter(self::FAMILIES, static fn(string $family): bool => $type->implementsInterface($family));
            // Conflict and DeadlineExceeded refine Runtime: the most specific family counts.
            $specific = array_filter($families, static fn(string $family): bool => array_filter($families, static fn(string $other): bool => is_subclass_of($other, $family)) === []);
            self::assertCount(1, $specific, $relative);
            self::assertTrue($type->implementsInterface(NoSqlException::class), $relative);
            $parent = $type->getParentClass();
            self::assertNotFalse($parent, $relative);
            self::assertStringStartsWith('KaririCode\\Exception\\', $parent->getName(), $relative . ': built on a kariricode/exception base');
        }

        self::assertSame(count(self::EXCEPTIONS), $checked);
    }

    // ── Package metadata and supply chain ────────────────────────────────

    #[Test]
    public function composerDeclaresArfaAsvsAndSpecVersions(): void
    {
        $composer = self::composer();

        self::assertSame(
            ['arfa' => ['version' => '1.3', 'level' => 1], 'asvs' => ['version' => '5.0', 'level' => 2], 'spec' => '4.8.1', 'error-code-range' => 'NS 6200–6399'],
            self::at($composer, 'extra', 'kariricode'),
            'Spec V4.3.3 E-044 and gate G4',
        );

        // Spec V4.3.3 §31: PHP, the integrator packages and the PSR
        // interface the package consumes; the drivers are suggestions,
        // reached only by the connections that adapt to them (ADR-003).
        self::assertSame(
            ['php' => '^8.4', 'kariricode/contract' => '^2.14.1', 'kariricode/exception' => '^2.1.4', 'kariricode/service-client' => '^5.0', 'psr/event-dispatcher' => '^1.0'],
            self::at($composer, 'require'),
        );
        self::assertSame(['ext-mongodb', 'ext-redis', 'mongodb/mongodb', 'predis/predis'], array_keys((array) self::at($composer, 'suggest')));
        // The drivers the suites run against, never a QA tool: the toolchain
        // comes from devkit.php (ADR-011).
        self::assertSame(['mongodb/mongodb' => '^2.5', 'predis/predis' => '^3.0'], self::at($composer, 'require-dev'));

        foreach (['require', 'require-dev', 'suggest'] as $section) {
            self::assertNull(self::at($composer, $section, 'kariricode/framework'), $section);
        }
    }

    #[Test]
    public function ecosystemPackagesAreImportedOnlyWhereTheyBelong(): void
    {
        $found = [];
        $imports = 0;

        foreach (self::sourceFiles() as $relative => $code) {
            preg_match_all('/^use ([A-Za-z]+(?:\\\\[A-Za-z]+)*)\\\\[A-Za-z]+(?: as [A-Za-z]+)?;/m', $code, $matches);

            foreach ($matches[1] as $namespace) {
                if (str_starts_with($namespace . '\\', self::SOURCE_NAMESPACE)) {
                    continue;
                }

                ++$imports;
                $prefixes = array_filter(array_keys(self::IMPORTS), static fn(string $prefix): bool => $namespace === $prefix || str_starts_with($namespace, $prefix . '\\'));
                $places = $prefixes === [] ? [] : self::IMPORTS[array_values($prefixes)[0]];
                $allowed = array_filter($places, static fn(string $place): bool => str_starts_with($relative, $place));

                if ($allowed === []) {
                    $found[] = $relative . ': ' . $namespace;
                }
            }
        }

        self::assertGreaterThan(0, $imports);
        self::assertSame([], $found, 'the engine and the rules depend on nothing outside the package (§31)');
    }

    /** The drivers adapt one client library each to the connection contract, and nothing else. */
    #[Test]
    public function driversAreFinalAndImplementTheConnectionContract(): void
    {
        $checked = 0;

        foreach (self::sourceFiles() as $relative => $code) {
            if (!str_starts_with($relative, 'Core/Driver/')) {
                continue;
            }

            ++$checked;
            $type = self::reflect($relative);
            $contract = match (true) {
                str_starts_with($relative, 'Core/Driver/Document/') => DocumentConnection::class,
                str_starts_with($relative, 'Core/Driver/Search/') => SearchConnection::class,
                default => RedisConnection::class,
            };
            self::assertTrue($type->isFinal(), $relative);
            self::assertTrue($type->implementsInterface($contract), $relative);
        }

        self::assertSame(4, $checked);
    }

    /** phpredis lives in the global namespace, out of reach of the import rule: it is checked here. */
    #[Test]
    public function onlyPhpRedisConnectionReachesPhpredis(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            if ($relative !== 'Core/Driver/KeyValue/PhpRedisConnection.php') {
                self::assertDoesNotMatchRegularExpression('/\\\\Redis(?:Exception|Sentinel|Cluster)?\b/', $code, $relative);
            }
        }

        self::assertStringContainsString('\\Redis', self::sourceFiles()['Core/Driver/KeyValue/PhpRedisConnection.php']);
    }

    /** The client and the registry serve every request of a worker: they hold no state of their own. */
    #[Test]
    public function theClientAndTheRegistryAreFinalReadonly(): void
    {
        foreach (['Core/KeyValue/RedisKeyValueClient.php', 'Core/Document/MongoDocumentClient.php', 'Core/Document/GridFsBucket.php', 'Core/Document/Operations.php', 'Core/Search/RestSearchClient.php', 'Core/Search/Operations.php', 'Core/Search/Reply.php', 'Core/Connection/ConnectionRegistry.php'] as $relative) {
            $type = self::reflect($relative);
            self::assertTrue($type->isFinal() && $type->isReadOnly(), $relative);
        }
    }

    /**
     * Spec V4.3.3 §12: no shared mutable service state. Every property of a
     * service is readonly, outside the documented exceptions.
     */
    #[Test]
    public function servicesKeepNoMutableStateOutsideTheDocumentedExceptions(): void
    {
        $mutable = [];

        foreach (self::sourceFiles() as $relative => $code) {
            $type = self::reflect($relative);

            if ($type->isInterface() || $type->isEnum() || str_starts_with($relative, 'Exception/')) {
                continue;
            }

            foreach ($type->getProperties() as $property) {
                if ($property->getDeclaringClass()->getName() === $type->getName() && !$property->isReadOnly()) {
                    $mutable[] = $type->getName() . '::$' . $property->getName();
                }
            }
        }

        sort($mutable);
        $expected = self::MUTABLE_STATE;
        sort($expected);
        self::assertSame($expected, $mutable);
    }

    /** Every PSR interface the sources use comes from a direct requirement. */
    #[Test]
    public function everyPsrInterfaceComesFromADirectRequirement(): void
    {
        $required = array_keys((array) self::at(self::composer(), 'require'));
        $vendor = (string) realpath(self::ROOT . '/vendor');
        $checked = 0;

        foreach (self::sourceFiles() as $relative => $code) {
            preg_match_all('/^use (Psr\\\\[A-Za-z\\\\]+);/m', $code, $matches);

            foreach ($matches[1] as $symbol) {
                ++$checked;

                if (!interface_exists($symbol) && !class_exists($symbol)) {
                    self::fail($relative . ' imports an unknown symbol: ' . $symbol);
                }

                $file = (string) (new ReflectionClass($symbol))->getFileName();
                self::assertStringStartsWith($vendor . '/', $file, $symbol);
                $package = implode('/', array_slice(explode('/', substr($file, strlen($vendor) + 1)), 0, 2));
                self::assertContains($package, $required, $relative . ': ' . $symbol);
            }
        }

        self::assertGreaterThan(0, $checked);
    }

    /** No duck typing and no debugging leftovers: types are checked by the language. */
    #[Test]
    public function noDuckTypingOrDebuggingCallsRemain(): void
    {
        foreach (self::sourceFiles() as $relative => $code) {
            self::assertDoesNotMatchRegularExpression('/\b(method_exists|property_exists|is_callable|call_user_func|error_log|var_dump|print_r|var_export|debug_zval_refcount)\s*\(/', $code, $relative);
        }
    }

    /** Spec V4.3.3 §30: no method of the package takes an `object`. */
    #[Test]
    public function noMethodTakesAnObjectParameter(): void
    {
        $found = [];

        foreach (self::sourceFiles() as $relative => $code) {
            foreach (self::reflect($relative)->getMethods() as $method) {
                foreach ($method->getParameters() as $parameter) {
                    $where = $method->getDeclaringClass()->getName() . '::' . $method->getName();

                    if ((string) $parameter->getType() === 'object') {
                        $found[] = $where . '($' . $parameter->getName() . ')';
                    }
                }
            }
        }

        self::assertSame([], $found);
    }

    #[Test]
    public function composerExposesTheQualityGates(): void
    {
        $scripts = self::at(self::composer(), 'scripts');
        self::assertIsArray($scripts);

        foreach ([...self::QUALITY_GATES, 'sbom', 'check'] as $gate) {
            self::assertArrayHasKey($gate, $scripts, 'composer ' . $gate);
        }
    }

    #[Test]
    public function supplyChainIsPinned(): void
    {
        self::assertDoesNotMatchRegularExpression('#^/?composer\.lock$#m', self::document('.gitignore'), 'composer.lock is committed (Spec V4.3.3 §32)');
        $workflows = self::glob('/.github/workflows/*.yml');
        self::assertNotEmpty($workflows);
        $actions = 0;

        foreach ($workflows as $workflow) {
            foreach (self::lines($workflow) as $number => $line) {
                $where = basename($workflow) . ':' . ($number + 1);

                if (preg_match('/^\s*(?:-\s*)?uses:\s*(\S+)/', $line, $match) === 1) {
                    ++$actions;
                    self::assertMatchesRegularExpression('/@[0-9a-f]{40}\z/', $match[1], $where . ': action pinned by commit SHA');
                }

                if (preg_match('/^\s*image:\s*(\S+)/', $line, $match) === 1) {
                    self::assertMatchesRegularExpression('/@sha256:[0-9a-f]{64}\z/', $match[1], $where . ': image pinned by digest');
                }
            }
        }

        self::assertGreaterThan(0, $actions);
    }

    // ── Documentation ────────────────────────────────────────────────────

    #[Test]
    public function documentationFollowsTheCanonicalLayout(): void
    {
        $adrs = self::glob('/docs/adr/ADR-*.md');
        self::assertCount(23, $adrs);

        foreach ($adrs as $path) {
            $adr = (string) file_get_contents($path);

            foreach (self::ADR_SECTIONS as $section) {
                self::assertMatchesRegularExpression('/^' . preg_quote($section, '/') . '$/m', $adr, basename($path));
            }
        }

        self::assertMatchesRegularExpression('/^- \*\*Status: (PENDING|PASS|FAIL)\*\*/m', self::document('docs/quality/QD-V433-COMPLIANCE.md'));

        foreach (['## Threat Model', '## ASVS 5.0', '## Supply Chain'] as $section) {
            self::assertStringContainsString($section, self::document('SECURITY.md'));
        }

        foreach (['## [4.0.0]', '### Spec V4.3.3 conformance (2026-12-06)', '**Breaking**', '**Fixed**', '**Security**'] as $heading) {
            self::assertStringContainsString($heading, self::document('CHANGELOG.md'));
        }
    }

    #[Test]
    public function documentationAndSourcesCiteTheCurrentSpec(): void
    {
        $texts = self::sourceFiles();

        foreach (['README.md', 'SECURITY.md', 'CONTRIBUTING.md', ...self::markdownUnder('docs')] as $relative) {
            if (!in_array(needle: $relative, haystack: self::HISTORICAL_RECORDS, strict: true)) {
                $texts[$relative] = self::document($relative);
            }
        }

        foreach ($texts as $relative => $text) {
            self::assertDoesNotMatchRegularExpression('/Spec V4\.0\b|Specification V4\.0\b|Directive V4\.0\b|\bE-013\b/', $text, $relative . ': cite Spec V4.3.3 and its errata numbers');
        }
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** @return list<string> paths relative to the root */
    private static function markdownUnder(string $directory): array
    {
        $root = (string) realpath(self::ROOT);
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $directory, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'md') {
                $files[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }

        sort($files);

        return $files;
    }

    /** @return list<string> */
    private static function glob(string $pattern): array
    {
        $paths = glob(self::ROOT . $pattern);

        return $paths === false ? [] : $paths;
    }

    /** @return list<string> */
    private static function lines(string $path): array
    {
        $lines = file($path);

        return $lines === false ? [] : $lines;
    }

    /** @return array<mixed> */
    private static function composer(): array
    {
        try {
            $composer = json_decode(self::document('composer.json'), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            self::fail('composer.json is not valid JSON: ' . $error->getMessage());
        }

        self::assertIsArray($composer);

        return $composer;
    }

    private static function at(mixed $data, string ...$keys): mixed
    {
        foreach ($keys as $key) {
            if (!is_array($data) || !array_key_exists($key, $data)) {
                return null;
            }

            $data = $data[$key];
        }

        return $data;
    }

    private static function document(string $relative): string
    {
        $path = self::ROOT . '/' . $relative;
        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }

    /** @return array<string, string> path relative to src/ => contents */
    private static function sourceFiles(): array
    {
        return self::phpFiles(self::ROOT . '/src');
    }

    /** @return array<string, string> */
    private static function phpFiles(string $directory): array
    {
        $files = [];
        $root = (string) realpath($directory);
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[substr($file->getPathname(), strlen($root) + 1)] = (string) file_get_contents($file->getPathname());
            }
        }

        ksort($files);
        self::assertNotEmpty($files);

        return $files;
    }

    /** @return ReflectionClass<object> */
    private static function reflect(string $relative): ReflectionClass
    {
        $name = self::SOURCE_NAMESPACE . str_replace('/', '\\', substr($relative, 0, -4));
        self::assertTrue(class_exists($name) || interface_exists($name) || enum_exists($name) || trait_exists($name), $name);

        return new ReflectionClass($name);
    }

    private static function namedTypeDeclarations(string $code): int
    {
        $tokens = array_values(array_filter(PhpToken::tokenize($code), static fn(PhpToken $token): bool => !$token->isIgnorable()));
        $count = 0;

        foreach ($tokens as $index => $token) {
            $declares = $token->is([T_CLASS, T_INTERFACE, T_ENUM, T_TRAIT]);
            $previous = $tokens[$index - 1] ?? null;
            $next = $tokens[$index + 1] ?? null;

            if ($declares && $previous?->is([T_DOUBLE_COLON, T_NEW]) !== true && $next?->is(T_STRING) === true) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * The printf family, whose arguments follow the format, and calls of a
     * callable the application supplies (an invoker, a recorder), whose
     * parameter names the package cannot know.
     */
    private static function isExempt(Node\Expr\CallLike $call): bool
    {
        if (!$call instanceof Node\Expr\FuncCall) {
            return false;
        }

        return !$call->name instanceof Node\Name
            || in_array(needle: $call->name->toLowerString(), haystack: ['sprintf', 'printf', 'vsprintf'], strict: true);
    }

    private static function countTokens(string $code, int $kind): int
    {
        return count(array_filter(PhpToken::tokenize($code), static fn(PhpToken $token): bool => $token->is($kind)));
    }
}
