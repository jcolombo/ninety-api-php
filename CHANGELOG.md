# Changelog

All notable changes to `jcolombo/ninety-api-php` are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

Post-audit documentation reconciliation against Ninety's official API help
article ("API Reference and Access").

### Changed

- **Rate limiter defaults aligned with Ninety's documented limit** — Ninety
  documents 25 requests/second per user (Thrive plan; 429 on excess, back off
  ≥ 1 second). Defaults changed from an "unpublished limits" defensive posture
  (`minDelayMs` 200 / `perMinute` 60 / `perHour` 3000) to sit just under the
  documented ceiling: `minDelayMs` **50** (~20 req/s bursts), `perMinute`
  **1200**, `perHour` **30000**. The 429 backoff base (`retryDelayMs` 2000ms)
  already exceeded the documented one-second minimum and is unchanged.
- README/OVERRIDES/RateLimiter docblock no longer claim Ninety "publishes no
  rate limits"; they now cite the documented 25 req/s per-user limit.
- README Authentication section documents official token facts: API access is
  **Thrive-plan only**; token expiry options 30/90/180/365 days (default 90,
  ~90-day rotation recommended); token shown once and unrecoverable; multiple
  tokens per user; Observers cannot generate tokens; `GET /teams` as the
  access smoke test.
- README Known API limitations extended with officially confirmed gaps: no
  read endpoint for Scorecard values (write/delete only), no webhooks or push
  notifications, no bulk-write operations, plan gating.

---

Audit loop 3 (multi-agent final verification) — docs/code alignment, classMap
hydration, and config-schema cleanup.

### Changed

- **classMap resource overloads now reach collection hydration** — after
  `EntityMap::overload('issue', MyIssue::class)`, collections (including the
  `Ninety` facade methods like `$ninety->issues()`) hydrate `MyIssue`
  instances as the README always claimed. An explicit constructor
  `$resourceClass` still wins; an invalid mapped class WARNs and falls back to
  the collection's `RESOURCE_CLASS` constant.
- **`path.logs` is now honored as a directory** (as the README documents):
  the log file inside it is named by `error.logFilename` (default
  `ninety.log`, previously an unread config key). A `path.logs` value ending
  in `.log`/`.txt` (or pointing at an existing file) is still used verbatim
  as the full file path.
- Docs corrected: connection singleton identity is **token + base URL** (not
  token alone) in README/OVERRIDES; the 0.1.0 changelog entry no longer
  claims URL-prefix cache invalidation.
- **Failed requests now count against the rate limiter** — 4xx/5xx responses
  reached the server, so they are recorded into the sliding windows; an error
  loop can no longer hammer the API unthrottled.
- `EntityMap::extractKey()` walks parent classes, so `MyIssue::list()` works
  for an app subclass even when only `Issue` is registered in the classMap.
- `Ninety` facade honors the `collection: true` classMap shorthand (resolves
  to `classMap.defaultCollection` with the entry's mapped resource) instead
  of failing to instantiate.
- devMode `REQUIRED_CONSTANTS` validation actually validates — it flags
  placeholder (empty-string) values instead of a `defined()` check that
  inheritance always satisfied.

### Removed

- Inert default-config keys that no code read: `connection.defaultName`,
  `error.formatting`, and the aspirational `testing.*` block beyond
  `testing.token` (the only key the live smoke runner uses).

---

Audit loop 2 (multi-agent edge-case audit) — hostile-input safety, pagination
loop guards, URL encoding, and token-scoped cache invalidation.

### Added

- `rateLimit.maxRetryAfterSeconds` config (default `120`) — caps how long a
  server-provided `Retry-After` header may block the process (`0` = uncapped);
  values beyond the cap WARN and clamp.
- `AbstractCollection::MAX_FETCH_ALL_PAGES` (default `1000`, overridable) —
  hard page cap for `fetchAll()`, with a WARN when it trips.
- `Cache::clearScope()` + `RequestAbstraction::scopePrefix()` — cache keys now
  carry a separable token-scope prefix (`ninetyapi-<scope>-<hash>`).

### Changed

- **Mutations invalidate only their own token's cache scope** — a mutation on
  connection A no longer wipes connection B's cached reads.
- `fetchAll()` stops (with a WARN) when a page yields no new records — a
  server repeating the same full page (ignored/capped paging params) can no
  longer loop forever on the `bare` (To-Dos) or `teamMap` (Rocks) shapes.
- `limit()` inputs are clamped: page floors to the domain's base (0-based
  `pageIndex` / 1-based `page`) and pageSize floors to 1 — a zero/negative
  size previously made `fetchAll()`'s short-page check permanently false.
- `fetchAll()` on GET-style collections (Teams) now marks `hasFetchedAll()`
  even when the single response is full-page-sized.
- Rocks' teamMap unwrap preserves teams with zero rocks in `groupedByTeam()`
  and WARNs (instead of silently skipping) on non-array team values.
- Dynamic path segments (resource IDs, KPI ids) are `rawurlencode()`d — an ID
  containing `/`, `?`, `#`, or spaces can no longer rewrite the request path.
- `Retry-After: 0` (or an already-elapsed deadline) now means "retry now"
  instead of falling back to exponential backoff.
- Body-less `POST …/query` requests classify as reads (a null query payload
  normalizes to an empty array), not cache-invalidating mutations.
- Whitespace-only response bodies decode as absent (`null`) instead of
  dispatching a spurious invalid-JSON WARN.
- Boolean hydration parses string forms strictly — `"false"`/`"0"`/`"off"`
  hydrate to `false` (previously PHP's `(bool) "false" === true` trap).
- Dirty tracking compares same-class objects by value — a new
  `DateTimeImmutable` carrying the same instant no longer flags the property
  dirty; `isDirty()` also resolves property aliases (e.g. Issues' `interval`).
- Cache-key body/query parts serialize via `serialize()` (total) instead of
  `json_encode()` (returns `false` on NAN/INF, collapsing distinct keys).

### Fixed

- **Enum hydration could throw** — a string-backed enum field receiving a JSON
  number (e.g. `"statusCode": 3`) raised an uncaught `TypeError` from
  `tryFrom()` under `strict_types`; it now falls back to the raw value with a
  devMode WARN like every other unknown enum value.
- **Rate limiter could throw** — `rateLimit.perMinute`/`perHour` at or below
  `safetyBuffer` tripped `min([])` (`ValueError`) on the first request;
  effective budgets now clamp to ≥ 1.
- `Cache::fetch()` unserializes with `allowed_classes` restricted to the SDK's
  own response graph — tampered cache files can no longer materialize
  arbitrary objects.

---

Audit loop 1 (multi-agent spec audit vs the official Swagger) — DTO-fidelity
and robustness fixes.

### Added

- `UPDATEONLY` resource constant — update-only fields per swagger
  (`Issue.completed`, `Todo.completed`/`archived`, `Rock.archived`/`userId`,
  `Milestone.ownedByUserId`/`followers`) are now excluded from create payloads
  so create bodies match the Create DTOs exactly.
- `Rock::createdRocks()` — the full 201 array from `POST /rocks` (which may
  contain multiple Rocks) stays accessible; the entity still hydrates from the
  first element.
- `AbstractCollection::clearResults()` — drop fetched results (which
  accumulate across `fetch()` calls) while keeping filters/sort/paging.
- Connection guards: resource/collection operations without a bound `Ninety`
  connection dispatch a clear FATAL error instead of a `TypeError`.

### Changed

- **Cache keys are scoped by a hash of the connection token** — responses
  cached under one Personal Access Token are never served to another.
- `Ninety::connect()` identity now includes the base URL — same token +
  different URL yields distinct connections; `disconnect($token)` drops all of
  a token's connections.
- Outbound `DateTimeInterface` values (any implementation, not just
  `DateTimeImmutable`) serialize as millisecond-precision UTC ISO 8601
  (`2026-06-30T23:59:59.000Z`), matching Ninety's documented wire shape.
- `AbstractCollection::where()` resolves resource property aliases (e.g.
  Issues' `interval` → `intervalCode`, the field the query DTO expects).
- Config `load()` overrides fully replace list values (no stale trailing
  elements from index-wise merges); maps still merge key-by-key.

### Fixed

- `datetime` hydration is total: malformed/empty date strings WARN and yield
  `null` instead of throwing; `DateTimeInterface` inputs convert cleanly;
  `date`-typed fields accept `DateTimeInterface` objects (formatted `Y-m-d`).
- `Log` creates its log directory when missing instead of silently dropping
  entries.
- Removed the unused `RequestResponse::$result` constructor parameter.

## [0.1.0] - 2026-07-24

Initial release — complete coverage of the Ninety Public API v1
(**25 operations / 18 paths / 7 domains** per the official Swagger spec).

### Added

- **Connection layer**: `Ninety::connect()` singleton-per-token with Bearer
  Personal Access Token auth; full request pipeline (cache check → rate-limit
  wait → Guzzle → 429 retry → error mapping → cache store/invalidate); raw
  `get()` / `post()` / `patch()` / `delete()` / `request()` escape hatches.
- **Static `Request` facade**: `fetch`, `query` (read-via-POST query DTOs),
  `create`, `update` (PATCH), `delete`, `custom`.
- **Entity layer**: `AbstractResource` (dirty tracking, enum-aware hydration,
  per-resource `ID_FIELD` for `id` vs `_id` domains, `SUPPORTS` guards for
  endpoints the API does not expose, inbound/outbound property aliases) and
  `AbstractCollection` (fluent `where` / `search` / `sort` / `limit` /
  `fetch` / `fetchAll` builder handling all three response envelopes —
  paginated, bare array, and Rocks' teamId-keyed map).
- **Resources**: `Issue`, `Todo`, `Rock` (wrapped create payload,
  entity-returning delete, embedded `milestones()`), `Milestone`
  (create/get/patch only), `Kpi` (query + `putScore` / `deleteScore` /
  `putNote` / `deleteNote` per-period upserts), `Team` (list only), `User`
  (fetch only), `Score` / `Note` value objects.
- **Collections**: `IssueCollection`, `TodoCollection` (1-based `page`,
  lowercase `sort`/`order`), `RockCollection` (required-field defaults,
  `groupedByTeam()`), `KpiCollection`, `TeamCollection` (GET list),
  `EntityCollection` (generic fallback).
- **Enums**: 12 PHP 8.1 backed string enums covering every enumeration in the
  spec (`IntervalCode`, `SortDirection`, `RockSortField`, `RockStatusCode`,
  `RockLevelCode`, `RockQuarter`, `RockFutureScope`, `PeriodInterval`,
  `KpiSortField`, `KpiUnit`, `KpiCurrency`, `KpiType`); public APIs accept
  enums or raw strings.
- **Configuration**: dot-notation config (`Configuration::get/set/load/overload`)
  over `default.ninetyapi.config.json` — connection, cache, rate limit,
  logging, error handling, testing, and `classMap` blocks.
- **`EntityMap` / classMap overloading**: host apps can substitute their own
  resource/collection subclasses statically or at runtime.
- **Rate limiter**: configurable min-delay + per-minute/per-hour sliding
  windows, `Retry-After`-aware 429 handling with automatic retries.
- **Caching**: file-backed GET response cache with invalidation on mutation;
  optional POST-`…/query` caching behind `cache.queryPosts`.
- **Error & log utilities**: severity-based dispatch (`log`/`echo`, optional
  native PHP errors), Ninety (NestJS) error-body parsing, optional file logging.
- **Tests**: fully offline PHPUnit suite (Guzzle MockHandler) asserting exact
  method/path/body/hydration for all 25 API operations plus unit coverage of
  every layer; optional live read-only smoke runner (`tests/validate`) gated on
  `NINETY_ACCESS_TOKEN` / local config.
- **Docs & examples**: full README (usage, coverage table, config reference,
  API quirks/limitations), `OVERRIDES.md` design-decision log, five runnable
  scripts under `examples/`.

[Unreleased]: https://github.com/jcolombo/ninety-api-php/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/jcolombo/ninety-api-php/releases/tag/v0.1.0
