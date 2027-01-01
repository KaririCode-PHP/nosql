# ADR-020: The Search Family over the Shared REST APIs

## Status

Accepted — V4.2.0 (resolves ADR-001 for the Search family, and ADR-004)

## Date

2026-12-16

## Context

ADR-001 kept the Search family out of the package until it could be
verified against its servers. The 4.0.0 tarball's version wrapped
elastic/elasticsearch-php and opensearch-php behind one interface, with
a fluent query builder, a bulk accumulator, scroll cursors, aliases and
index templates around them; none of it ran against a server, and the
review of 2026-12-06 found the bulk accumulator counting two lines for
every delete action (ADR-004).

The gates can now run Elasticsearch 9.6.0 and OpenSearch 3.10.1, each
as one node on 127.0.0.1, from the official archives checked against
their published SHA-512. Probed side by side, the two servers answer
the APIs an application needs every day with the same requests,
statuses and bodies: the document APIs (`_doc`, `_create`, `_update`,
`_mget`), `_bulk`, `_search`, `_search/scroll`, `_count`,
`_delete_by_query`, the index, mapping and refresh APIs, `_aliases`,
`_alias` and `_index_template`. A missing index is 404
`index_not_found_exception` on both, an id that exists on create 409
`version_conflict_engine_exception`, a query the parser refuses 400
`parsing_exception`, a delete of a missing document 404 with `result:
not_found`, an update that changes nothing 200 with `result: noop`.

Where they part matters as much:

- elasticsearch-php 9 checks every successful answer for the header
  `X-Elastic-Product: Elasticsearch` and throws ProductCheckException
  without it; OpenSearch does not send it, so that client cannot serve
  OpenSearch. opensearch-php 2 brings a transport stack of its own
  (ext-curl, ezimuel/ringphp, php-http/discovery). Wrapping both means
  two transports and two exception trees to map, for the same APIs.
- `DELETE /logs-*` is refused by Elasticsearch, whose
  `action.destructive_requires_name` is true by default since 8.0, and
  deletes every matching index on OpenSearch, where it is false.
- Point-in-time searches are `_pit` on Elasticsearch and
  `_search/point_in_time` on OpenSearch; scroll is the same on both.

### Prior Art

- Elasticsearch REST API reference and OpenSearch API reference: the
  document, bulk, search, scroll, count, delete-by-query, index, alias
  and index-template APIs.
- elastic/elasticsearch-php 9 and opensearch-project/opensearch-php 2:
  the bodies are the DSL as arrays; typed endpoints over a transport.
- ADR-002 (this package): method names mirror the store's own; ADR-017:
  one client per family, failures mapped in one place.

## Decision

- `Contract\Search\SearchClient` names its operations after the REST
  APIs (`index`, `create`, `get`, `mget`, `update`, `delete`, `bulk`,
  `search`, `count`, `deleteByQuery`, `createIndex`, `putMapping`,
  `updateAliases`, `putIndexTemplate`, …); `scan()` reads every hit
  through the scroll API; `request()` reaches any other API and returns
  its decoded answer.
- `Search\RestSearchClient` is the only implementation and serves both
  servers: it builds each HTTP request, sends it through a
  `Contract\Search\SearchConnection` and reads the JSON answer by type.
  The connection only carries requests (ADR-021). Neither vendor's
  client is a dependency.
- The query DSL stays arrays. Search, count and delete-by-query bodies,
  documents, changes, mappings and templates are the arrays the APIs
  take, sent as JSON objects: an empty array becomes `{}`, and a list
  where an object is due is refused before sending (6306). There is no
  builder (ADR-004).
- `get()` returns a StoredDocument with the version, sequence number and
  primary term, which conditional writes take back (`WriteOptions`,
  `if_seq_no` and `if_primary_term`); a conflict throws
  VersionConflictException 6301. `update()` reports what happened
  (`Updated`, `Noop`, `Created` by an upsert, `NotFound`); `delete()`
  says whether a document was there.
- Partial results are failures. Searches send
  `allow_partial_search_results=false`, so a failed shard fails the
  search instead of dropping its hits, and an answer with `timed_out:
  true` throws OperationTimedOutException 6303. The parameter reaches
  neither the later pages of a scan nor a count; since 6.1.0 their
  answers are checked for the shards that took part, and one that is
  missing throws 6300.
- `scan()` uses scroll (kept alive one minute, sorted by `_doc` unless
  the body sorts), reads each page as the loop asks, and clears the
  scroll in a `finally`, so a loop left early frees it too; a clear
  that fails is reported by its event, and the server drops the scroll
  when its minute ends.
- Names are checked before anything is sent. An API that acts on one
  index, alias or template takes one exact name (lowercase, 1 to 255
  bytes, not `.` or `..`, not starting with `-`, `_` or `+`, no
  wildcard, comma, space, `#`, `:` or, since 6.1.0, `%`), so a pattern
  never reaches `deleteIndex()` on either server; reads (`search`,
  `scan`, `count`, `refresh`) take names and patterns. Ids are 1 to 512
  bytes of UTF-8, not `.` or `..`, and are percent-encoded in the path.
- `bulk()` sends NDJSON and counts the answer's items by result; the
  actions that failed are reported by position in
  SearchBulkFailedException 6302, whose result counts what took effect.
- Every error answer becomes a coded exception in one place
  (`Search\Failures`): 401 is a refused connection (6200), a missing
  index or alias 6305, 409 a version conflict (6301), 429 a rejection
  with its Retry-After (6304), 408 and 504 a time limit (6303), any
  other status 6300 with the status and the error's type. The error's
  reason, which can quote ids and queries, stays in `$reply`.
- Answers the APIs define as outcomes are results, not failures: a
  missing document (`get()` null, `exists()` false, `delete()` false,
  `update()` NotFound), a missing alias (`resolveAlias()` empty).
- Each operation dispatches one CommandExecuted or CommandFailed event
  named after it (ADR-013); the pages after a scan's first are `scroll`
  and its end `clearScroll`. Bodies, ids and queries are never in an
  event or a message.

## Amendment — within 6.x (2026-12-29)

6.1.0 refuses two things that 6.0.1 accepted, as exceptions to Specification
4.11.0 §32.3:

- A name or a pattern with `%` is ArgumentException 6306, for security: the
  request could reach other indexes than the one that the name seemed to be.
  `request()` still reaches an index whose name holds one.
- A scan or a count that lacks a shard is SearchRequestFailedException 6300.
  6.0.1 gave the part that arrived as the whole.

## Amendment — 6.2.0 (2027-01-01): a refresh, and a scan of nothing

- `refresh()` throws 6300 when a shard failed, as a count does. Only the shards that
  failed count: a replica that no node holds is part of the total and of nothing else,
  and a cluster of one node always has some. Until now the call returned without an
  error, an exception to Specification 4.11.0 §32.3 made to correct a wrong result.
- A first page without hits and without a `_scroll_id` is the end of a scan: OpenSearch
  opens no scroll where a pattern matches no index, and the scan threw 6307. A page with
  hits still has to name its scroll.

## Consequences

### Positive

- Every operation and failure code has run against Elasticsearch 9.6.0
  and OpenSearch 3.10.1, through one client and one integration suite.
- No vendor client or transport in the dependency tree: requests go
  through kariricode/service-client's HTTP transport (ADR-021).
- A wildcard delete of indexes cannot be sent by the typed API on either
  server, whatever the server's setting.

### Negative

- The vendor clients' extras are not offered: node sniffing, retries
  with backoff, the bulk and scroll helpers, typed endpoints for every
  API. `request()` reaches any API with arrays.
- No point-in-time searches: the two servers' APIs differ, and scroll
  serves both; Elasticsearch recommends point in time with
  `search_after` for deep pagination, which `request()` and `search()`
  can do.
- The integration suite needs both servers; CI downloads both archives
  (about 1.1 GB) on every run.

## Alternatives Considered

- **Wrap elasticsearch-php and opensearch-php:** two transports and two
  exception trees for the same APIs, and elasticsearch-php refuses any
  server that does not identify itself as Elasticsearch.
- **Wrap elasticsearch-php only:** OpenSearch would be left out, though
  it answers the same requests.
- **A package per server:** two copies of the same client.
- **Restore the tarball's builder and accumulator:** ADR-004.

## References

- ADR-001; ADR-002; ADR-004; ADR-006; ADR-013; ADR-017; ADR-021;
  SPEC-001 §5.
- Elasticsearch REST API reference ("Document APIs", "Bulk API",
  "Search API", "Scroll API", "Count API", "Delete by query API",
  "Index APIs", "Aliases", "Index templates", "Optimistic concurrency
  control", `action.destructive_requires_name`); OpenSearch API
  reference; elastic/elasticsearch-php 9 (`ProductCheckException`).
