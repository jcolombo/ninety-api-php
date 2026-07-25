# OVERRIDES — Design Decisions & Intentional Patterns

This SDK follows the architecture of its sibling packages (`niftyquoter-api-php`
being the closest reference: Configuration → connection singleton → static
Request layer → RequestAbstraction/RequestResponse → entity layer with
AbstractResource / AbstractCollection + EntityMap + config classMap). This
document tracks every place this package **intentionally deviates** from that
pattern, driven by how the Ninety Public API actually behaves. Each decision has
a unique `OVERRIDE-NNN` identifier.

Ground truth for all API-shape claims: the official OpenAPI spec at
`https://api.public.ninety.io/v1/swagger-json` (25 operations / 18 paths / 7 tags).

---

## OVERRIDE-001: Read-via-POST `query()` Replaces GET `list()`

**Files**: `src/Request.php`, `src/Utility/RequestAbstraction.php`, `src/Entity/AbstractCollection.php`

Ninety reads lists through **POST `…/query`** endpoints carrying a JSON query
DTO (the only GET list in the whole API is `/teams`). The static `Request`
facade therefore exposes `query()` (POST body) instead of niftyquoter's
GET-based `list()`, and `RequestAbstraction` carries **two payload slots**:
`data` (mutation payload) vs `body` (query DTO). A POST to a `…/query` path is
classified as a *read*: it never invalidates cache and is optionally cacheable
(see OVERRIDE-013). The cache key covers the query body so different DTOs cache
separately, and is scoped by a hash of the connection token so two connections
never share cached responses.

**Justification**: Treating query POSTs as mutations would wrongly scrub cache
and make read caching impossible; treating them like GETs needs the body in the
cache key.

---

## OVERRIDE-002: Single Bearer-Token Auth, Singleton Per Token

**Files**: `src/Ninety.php` (`connect()`)

`Ninety::connect(string $token, ?string $url = null)` — one Personal Access
Token, sent as `Authorization: Bearer …`. Connections are cached per
token + base URL (niftyquoter keys on email + API key): the same token against
a different base URL is a distinct connection, and `disconnect($token)` drops
all of that token's connections.

**Justification**: Ninety's only auth scheme is a Bearer PAT (JWT). The token
identifies the account; folding the base URL into the identity keeps
staging/production targets from silently sharing a connection.

---

## OVERRIDE-003: PATCH Is the Update Verb

**Files**: `src/Utility/HttpMethod.php`, `src/Request.php` (`update()`), `src/Ninety.php` (`patch()`)

`HttpMethod` gains `PATCH`, and `Request::update()` issues PATCH (not PUT —
Ninety has no PUT endpoints anywhere). Combined with dirty tracking, `update()`
sends **only changed fields**, which is exactly what a PATCH semantic wants.

**Justification**: Exact spec compliance; all five update operations in the
swagger are PATCH.

---

## OVERRIDE-004: Per-Collection Envelope/Style Constants

**Files**: `src/Entity/AbstractCollection.php`, all `src/Entity/Collection/*.php`

Ninety's list responses come in **three shapes** and two pagination/sort
dialects. Instead of one hardcoded list format, collections declare their
behavior via constants:

- `QUERY_VIA`: `'query'` (POST `…/query`) or `'get'` (Teams only)
- `QUERY_SHAPE`: `'paginated'` (`{items[], totalCount, …}` — Issues, KPIs),
  `'bare'` (raw JSON array — To-Dos, Teams), `'teamMap'` (object keyed by
  teamId — Rocks)
- `PAGINATION_STYLE`: `'pageIndex'` (0-based) or `'page'` (1-based — To-Dos)
- `SORT_STYLE`: `'sortField'` (`sortField`/`sortDirection`, UPPERCASE) or
  `'sort'` (`sort`/`order`, lowercase — To-Dos)

`ingestBody()` unwraps per shape; `fetchAll()` picks its exhaustion heuristic
per shape (server `totalCount` when available, otherwise short/empty page).

**Justification**: One fluent builder API for callers, exact wire formats per
domain, zero per-domain fetch code.

---

## OVERRIDE-005: Rocks teamId-Map Unwrap + `groupedByTeam()`

**Files**: `src/Entity/AbstractCollection.php` (`ingestBody()`), `src/Entity/Collection/RockCollection.php`

`POST /rocks/query` returns `{ "<teamId>": RockResponseDTO[], … }` — no
envelope. The collection **flattens** all teams' Rocks into the normal iterable
set (so Rocks behave like every other collection) and additionally preserves
the server's grouping, exposed via `groupedByTeam(): array<teamId, Rock[]>`.

**Justification**: Callers get both views without a second request; discarding
the grouping would lose information the API deliberately provides.

---

## OVERRIDE-006: `QUERY_DEFAULTS` for Mandatory Query Fields

**Files**: `src/Entity/AbstractCollection.php` (`buildQueryBody()`), `src/Entity/Collection/RockCollection.php`

The Rocks query DTO **requires** `sortField`, `sortDirection`, `pageSize`, and
`pageIndex`. Collections may declare `QUERY_DEFAULTS` (merged first, caller
values win) plus `DEFAULT_PAGE_SIZE`; RockCollection ships the API's documented
defaults (`dueDate`/`DESC`, size 10) so `$ninety->rocks()->fetch()` works with
zero boilerplate. Note: the defaults are string literals, not `Enum->value`,
because enum fetches in constant expressions require PHP 8.2.

**Justification**: A query builder that 400s unless every caller re-supplies
API-mandated constants is not a builder.

---

## OVERRIDE-007: `SUPPORTS` Operation Guard

**Files**: `src/Entity/AbstractResource.php` (`guardSupported()`), `Milestone`, `Team`, `User`, `Kpi`, `Score`, `Note`

New resource constant `SUPPORTS` lists which of `fetch|create|update|delete`
the API actually exposes. Unsupported calls dispatch a FATAL error ("the Ninety
API exposes no such endpoint") and return **without any network activity**.
Applied to: Milestone (no delete), Team (list-only), User (fetch-only), Kpi
(query + sub-resources only), Score/Note (no standalone endpoints).

**Justification**: Ninety's domains are extremely asymmetric. Sending doomed
requests wastes rate-limit budget and produces confusing 404s; silently
no-op'ing would hide bugs.

---

## OVERRIDE-008: Per-Resource `ID_FIELD` (`id` vs `_id`)

**Files**: `src/Entity/AbstractResource.php`, `Rock`, `Milestone`, `Kpi`

Issues/To-Dos/Teams/Users/Scores/Notes identify records as `id`; **Rocks,
Milestones, and KPIs use `_id`** (raw Mongo ObjectId field). The `ID_FIELD`
constant drives hydration, `id()`, URL building, and payload exclusion.

**Justification**: Hardcoding `id` (the sibling-package assumption) breaks
three of seven domains.

---

## OVERRIDE-009: Inbound/Outbound Property Aliases

**Files**: `src/Entity/AbstractResource.php` (`PROP_ALIASES`, `OUTBOUND_ALIASES`), `src/Entity/Resource/Issue.php`

Issues send their classification as `interval` in create/update DTOs but
receive it as `intervalCode` in responses (and the query filter uses
`intervalCode` too). The SDK stores the canonical response field, accepts the
DTO name as a caller alias (`PROP_ALIASES`), and renames on the wire
(`OUTBOUND_ALIASES`) — so dirty tracking, hydration, and payloads all agree.

**Justification**: Preserving the API's field asymmetry exactly while giving
callers one coherent property.

---

## OVERRIDE-010: Rock Create Wrapper, Array 201, Entity-Returning Delete

**Files**: `src/Entity/Resource/Rock.php` (`buildCreatePayload()`), `src/Entity/AbstractResource.php` (`extractEntityData()`, `delete()`)

Three Rock-specific spec quirks, all honored exactly:

1. Create bodies are wrapped: `{rock: {...CreateRockDataDTO}, addCreatorToFollowersList}`
   — the flag rides outside the rock data (helper: `addCreatorToFollowers()`).
2. The 201 create response is an **array** of RockResponseDTO;
   `extractEntityData()` hydrates from the first element (list-shaped bodies are
   handled generically in the base class).
3. `DELETE /rocks/{id}` returns **200 with the soft-deleted Rock** (every other
   delete is 204/empty). `delete()` re-hydrates the entity when a body comes
   back, so post-delete state (`deleted = true`) is readable; it still returns
   `bool` for a uniform caller contract.

**Justification**: Exact spec fidelity where Rocks diverge from every other
domain.

---

## OVERRIDE-011: Scorecard Scores/Notes as KPI Sub-Resource Upserts

**Files**: `src/Entity/Resource/Kpi.php`, `Score.php`, `Note.php`

Scores and Notes have no standalone CRUD — they are **per-period upserts** under
a KPI, keyed by `periodStartDate`. Modeled as methods on `Kpi` — `putScore()`,
`deleteScore()`, `putNote()`, `deleteNote()` — rather than resource classes with
their own lifecycles. `Score`/`Note` exist only as typed value objects for the
upsert responses. `Kpi::forId()` targets a known Id without a query round-trip.
`DateTimeInterface` period values are normalized to Ninety's documented
millisecond-precision UTC ISO 8601 (`Y-m-d\TH:i:s.v\Z`); the periodStartDate is
`rawurlencode()`d in DELETE paths.

**Justification**: Pretending upserts are create/update pairs would misrepresent
the API (POST on an existing period overwrites it, returns 200 not 201).

---

## OVERRIDE-012: PHP 8.1 Backed Enums Throughout

**Files**: `src/Enum/*.php` (12 enums), `src/Utility/Converter.php`, `src/Entity/AbstractResource.php`

Every enumeration in the swagger ships as a backed string enum, wired into
hydration via the `enum:FQCN` PROP_TYPE. Public APIs accept **enum instances or
raw strings** (`ResolvesValue` trait); hydrated props come back as enums;
transport serializes `->value`. `SortDirection` additionally handles the
To-Dos lowercase `order` dialect.

**Justification**: The sibling packages predate enum usage; on PHP 8.1+ typed
enums catch invalid values at the edge instead of as API 400s.

---

## OVERRIDE-013: Query-POST Caching Behind `cache.queryPosts`

**Files**: `src/Cache/Cache.php`, `src/Cache/ScrubCache.php`, `src/Utility/RequestAbstraction.php`

GET responses cache as usual. POST `…/query` responses — reads in POST clothing
— are cacheable **only** when `cache.queryPosts` is enabled (default `false`),
with the request body — and a hash of the connection token — folded into the
cache key as a separable prefix. Mutations clear every entry for **their own
token's scope** (Ninety's cross-domain relationships make URL-prefix
invalidation unsafe, but other tokens' caches survive; see `ScrubCache` /
`Cache::clearScope()`).

**Justification**: Most of Ninety's read traffic is query-POSTs; a GET-only
cache would be near-useless, but caching queries by default risks stale list
results, so it's opt-in.

---

## OVERRIDE-014: Configurable 429-Aware Rate Limiter

**Files**: `src/Utility/RateLimiter.php`, `src/Ninety.php` (`execute()`)

Ninety documents **25 requests per second per user** (Thrive plan, per-second
window; exceed → 429; back off ≥ 1 second before retrying). The limiter ships
fully configurable defaults that stay under that ceiling (`minDelayMs` 50 →
~20 req/s bursts, plus conservative per-minute `1200` / per-hour `30000`
sliding windows, per connection) and honors server signals: `Retry-After`
headers (delta-seconds or HTTP-date) take precedence — capped at
`rateLimit.maxRetryAfterSeconds` (default 120s) so a hostile header can't
block the process — and 429 responses retry automatically up to
`rateLimit.maxRetries` with exponential backoff whose base (`retryDelayMs`
2000ms) already exceeds the documented one-second minimum. Mutations retry
too: an HTTP 429 means the request was rejected before processing, so a
re-send cannot double-apply.

**Justification**: Ninety enforces only a per-second window; the SDK's
per-minute/per-hour windows are an extra client-side courtesy a host app can
loosen or disable, while the documented 25 req/s ceiling and ≥1s backoff rule
are complied with out of the box.

---

## OVERRIDE-015: Soft Failures — SDK Never Throws on API Errors

**Files**: `src/Utility/Error.php`, `src/Ninety.php`

API-level failures (4xx/5xx, connect errors, invalid JSON, non-array bodies)
never raise exceptions; they produce unsuccessful `RequestResponse` objects and
dispatch through configurable severity handlers (`log` / `echo`, plus optional
native PHP errors via `error.triggerPhpErrors`). Error bodies are parsed from
Ninety's NestJS shapes (`{statusCode, message, error}`, message may be a
validation array). Empty 204 bodies decode to `null` by design.

**Justification**: Matches the sibling packages' resilience contract while
mapping Ninety's specific error envelope.

---

## OVERRIDE-016: No Faked Endpoints — API Gaps Stay Gaps

**Files**: `src/Entity/Resource/{Milestone,Team,User,Kpi}.php`, `README.md`

The public API has real holes: no Milestone delete/query, no Team CRUD beyond
the list, no User list/CRUD beyond single get, no KPI create/get/patch/delete.
The SDK does **not** synthesize workarounds (e.g. emulating a Milestone list by
querying all Rocks) — gaps are guarded (OVERRIDE-007), documented in the README,
and left to the raw escape hatches if Ninety ships the endpoints later.

**Justification**: A wrapper that invents endpoints breaks the moment the real
ones appear, and hides genuine API limitations from integrators.
