# Contributing to KaririCode NoSQL

Part of the KaririCode Framework. Contributions follow **ARFA 1.3 (Level 1)**
and the **KaririCode Specification 4.11.1**. A pull request is mergeable only
when `composer check` passes.

## Requirements

- PHP 8.4+ and Composer 2
- The redis extension (phpredis 6.1 or later) for PhpRedisConnection's
  suite, and a Redis server, 6.2 or later, for the Key-Value integration
  suite (below)
- The mongodb extension (2.5 or later) and a MongoDB replica set with
  test commands on for the Document suite (below)
- Elasticsearch and OpenSearch, one node each, for the Search suite
  (below)
- [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`):
  the release that [ci.yml](.github/workflows/ci.yml) pins by version and
  SHA-256; pcov or Xdebug for mutation testing; Valgrind for the
  instruction lanes

There is no QA tool in `require-dev`, no Docker and no Makefile: kcode
installs the toolchain pinned in `devkit.php` into `.kcode/` and runs it
with the configs committed at the root (ADR-011). `require-dev` holds
only predis/predis and mongodb/mongodb, which the suites run against.

```bash
git clone https://github.com/KaririCode-PHP/nosql.git
cd nosql
composer install     # the runtime and Predis, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan, fail-closed tests
composer perf-cachegrind  # the instruction lanes, under Valgrind
```

### The Redis server of the Key-Value suite

The integration suite runs the same tests through phpredis and through
Predis against the server that `NOSQL_REDIS_HOST` names, and is skipped
without it. CI runs Redis 7.4, the image pinned by digest. By hand, with a server that holds nothing else and listens
only on the loopback:

```bash
redis-server --bind 127.0.0.1 --port 6399 --save '' --daemonize yes
export NOSQL_REDIS_HOST=127.0.0.1:6399
composer test
redis-cli -p 6399 shutdown nosave
```

The tests write to the databases 0 and 1, add an ACL user and close
connections. Each test removes its own keys and user afterwards, and none
empties a database.

### The MongoDB replica set of the Document suite

The Document suite runs against a real replica set named by two
variables, and is skipped without them. CI uses the official MongoDB
9.0.9 archive, checked against its SHA-256, the way
`.github/workflows/ci.yml` shows; by hand:

```bash
mongod --dbpath "$PWD/build/mongo" --bind_ip 127.0.0.1 --port 27017 \
       --replSet rs0 --setParameter enableTestCommands=1 --fork --logpath "$PWD/build/mongod.log"
php -r '(new MongoDB\Driver\Manager("mongodb://127.0.0.1:27017/?directConnection=true"))->executeCommand("admin", new MongoDB\Driver\Command(["replSetInitiate" => ["_id" => "rs0", "members" => [["_id" => 0, "host" => "127.0.0.1:27017"]]]]));'
sleep 5   # the member elects itself primary
export NOSQL_MONGODB_HOSTS=127.0.0.1:27017 NOSQL_MONGODB_REPLICA_SET=rs0
composer test
```

`enableTestCommands` lets the tests set the `failCommand` fail point,
which makes the server fail a command on demand; use a server that
holds nothing else. The tests drop the `kc_nosql_it` database and kill
every session before each test. The fail points are global to the
server, so `composer mutation` runs one mutant at a time.

### The search servers of the Search suite

The Search suite runs the same tests against Elasticsearch and against
OpenSearch, each named by a variable, and is skipped for a server that
is not named. CI uses Elasticsearch 9.6.0 and the minimal distribution
of OpenSearch 3.10.1, the official archives checked against their
SHA-512, the way `.github/workflows/ci.yml` shows. Both refuse to run as
root. By hand, for nodes that hold nothing else and listen only on the
loopback:

```bash
cat >> elasticsearch-9.6.0/config/elasticsearch.yml <<'YAML'
network.host: 127.0.0.1
http.port: 9200
discovery.type: single-node
xpack.security.enabled: false
xpack.ml.enabled: false
YAML
cat >> opensearch-3.10.1/config/opensearch.yml <<'YAML'
network.host: 127.0.0.1
http.port: 9201
transport.port: 9301
discovery.type: single-node
YAML
ES_JAVA_OPTS="-Xms512m -Xmx512m" elasticsearch-9.6.0/bin/elasticsearch -d -p es.pid
OPENSEARCH_JAVA_HOME="$PWD/opensearch-3.10.1/jdk" OPENSEARCH_JAVA_OPTS="-Xms512m -Xmx512m" opensearch-3.10.1/bin/opensearch -d -p os.pid
export NOSQL_ELASTICSEARCH_URL=http://127.0.0.1:9200 NOSQL_OPENSEARCH_URL=http://127.0.0.1:9201
composer test
```

Security is off on these nodes only because they are throwaway ones on
the loopback; never run a cluster that way. Every index and template a
test makes has a name of its own (`kc-nosql-it-…`) and is deleted by
that exact name afterwards.

## Quality Gates

| Gate | Command | Must report |
|---|---|---|
| Tests | `composer test` (`kcode test --testsuite=unit` for one suite) | OK, no warnings, notices, risky tests or deprecations |
| Conformance | `composer test-conformance` | OK |
| PHPStan, level max, strict and PHPUnit rules, cognitive complexity ≤ 15, `src` and `tests` | `composer phpstan` | `[OK] No errors` |
| Psalm, error level 1 | `composer psalm` | `No errors found!` |
| PER Coding Style | `composer cs-check` (`composer cs-fix` to apply) | 0 files to fix |
| Complexity (§13) | `composer complexity` (`kcode complexity`) | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4; `tools/complexity-baseline.json` may only shrink |
| Mutation testing | `composer mutation` | MSI ≥ 80 and covered MSI ≥ 80 |
| Security | `composer security` (`kcode secret:scan`, `kcode test --group=fail-closed`) | valid manifest and lock, no advisories in either lock, no secrets, the `fail-closed` tests OK |
| SBOM | `composer sbom` (`kcode sbom`) | CycloneDX 1.5 written to `sbom.cdx.json` |
| Instruction lanes (§13.4) | `composer perf-cachegrind` (`kcode perf:cachegrind`) | `nosql-keyvalue` and `nosql-search` within 1% of `tools/quality/devkit-instructions.json`, in the `opcache` and `jit` modes (ADR-023) |

A surviving mutant is either killed with a test or documented as equivalent
in the [QD-V480 record](docs/quality/QD-V480-COMPLIANCE.md). The `fail-closed` group
(`kcode test --group=fail-closed`) holds the cases of SPEC-001 §11.4.

## Code Standards

1. `declare(strict_types=1)` in every file; one class, interface, enum or
   trait per file.
2. Concrete classes are `final`; values, the client and the registry are
   `final readonly`.
3. No `toArray()`/`fromArray()`/`jsonSerialize()`, no getters without logic
   (public readonly properties instead), no Manager/Helper/Util names, no
   duck typing (`method_exists()` and its kin), no `object` parameters.
4. No shared mutable state (Specification 4.11.1 §12): the only mutable
   state is each driver's open client and the search connection's host
   in use, and the conformance suite lists it.
5. A command is built in protocol order as a `Command`; keys are `Key`
   values, so the prefix applies (ADR-012, ADR-015). A new command gets a
   method in its group, a decoder in `Replies` when its reply type is new,
   a line in `CommandMappingTest` and a line in the end-to-end check.
6. Replies are decoded by the Redis command reference and never cast:
   anything else throws an `UnexpectedReplyException`, with the
   `ReplyShape` the reply should have had. Document replies go
   through `Core\Document\Replies`, and every driver exception through
   `Core\Document\Failures`, the one place that maps them to codes
   (ADR-017).
7. Every exception carries a code from block NS 6200–6399, implements
   `Exception\NoSqlException` and belongs to one kariricode/contract
   family through its kariricode/exception base (ADR-006). Each code has
   its own final class with a private constructor, and each rule its own
   named constructor, which takes no text from its caller (Specification
   4.8.1 §8.4; ADR-022); `ExceptionShapeTest` checks it. `src` throws no
   SPL exception, and messages never contain values, keys or credentials.
8. Only the drivers reach phpredis and Predis; only the Document
   classes reach mongodb/mongodb; only HttpSearchConnection and
   SearchConnectionParams reach kariricode/service-client; PSR-14 is
   imported only by the clients and the event runners. No HTTP library
   from outside the ecosystem is required: the Search family's HTTP is
   kariricode/service-client's.
9. Patterns anchor with `\A` and `\z`; comparisons are strict.
10. Calls with three or more arguments name them (Specification 4.11.1
    §30); methods take at most four parameters, with option values where
    Redis or MongoDB take options together.

### Documentation

- Every type has a docblock with its role, preconditions, thread safety,
  side effects, an example and references (Specification 4.11.1 §17).
- No tautological docs ("Gets the…", "Represents a…") and no
  `{@inheritDoc}`.

### Testing

- Every behaviour change comes with a test; every bug fix with a regression
  test, and the defect is reproduced on the previous code first.
- The Key-Value unit suites need no server: the client runs over a
  recording connection, the drivers over doubles of `\Redis` and
  `Predis\ClientInterface`. The integration suite runs a real
  `Predis\Client` over a scripted node connection, and both drivers
  against the Redis server above: what phpredis, Predis or the server
  does by itself (pooled sockets, lost connections) has its test there,
  because a double cannot show it.
- The Document suite runs against the replica set above, with no double
  of the library: each failure it maps is produced by the server, with
  the `failCommand` fail point where needed.
- The Search suite runs against both servers above through
  service-client's HttpTransport; the unit suites run RestSearchClient
  over a scripted connection and HttpSearchConnection over a scripted
  service-client Transport.
- Changes to a driver or to a command are also run against a local Redis
  through both drivers before release.
- Build exceptions inside a test, not in a data provider, so coverage and
  mutation testing attribute them to it.

## Architecture Decisions

Read `docs/adr/` before structural changes. New decisions get an ADR named
`ADR-NNN-title.md` with the sections Status, Date, Context (with Prior
Art), Decision, Consequences (Positive, Negative), Alternatives Considered
and References.

## Pull Request Process

1. Branch from `main`.
2. Write the failing test first.
3. Implement, then run `composer check`.
4. Add an entry under `[Unreleased]` in `CHANGELOG.md`.
5. Reference the ADRs and SPEC sections your change touches.
