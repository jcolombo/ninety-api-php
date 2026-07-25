<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity;

use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Enum\SortDirection;
use Jcolombo\NinetyApiPhp\Ninety;
use Jcolombo\NinetyApiPhp\Request;
use Jcolombo\NinetyApiPhp\Utility\Converter;
use Jcolombo\NinetyApiPhp\Utility\Error;
use Jcolombo\NinetyApiPhp\Utility\ErrorSeverity;
use Jcolombo\NinetyApiPhp\Utility\HttpMethod;

/**
 * Base collection: a fluent builder over Ninety's read-via-POST `…/query`
 * endpoints (and the lone GET list, /teams), plus an iterable result set.
 *
 * Child collections declare how their domain queries through constants:
 *  - RESOURCE_CLASS     FQCN of the AbstractResource this collection yields
 *  - QUERY_VIA          'query' (POST /{path}/query — the Ninety norm) or
 *                       'get' (plain GET /{path} — Teams only)
 *  - QUERY_SHAPE        Response envelope:
 *                         'paginated' → {items[], totalCount, …} (Issues, KPIs)
 *                         'bare'      → raw JSON array (To-Dos, Teams)
 *                         'teamMap'   → {teamId: RockDTO[], …} (Rocks)
 *  - PAGINATION_STYLE   'pageIndex' (0-based pageIndex/pageSize) or
 *                       'page' (1-based page/pageSize — To-Dos)
 *  - SORT_STYLE         'sortField' (sortField/sortDirection, UPPERCASE) or
 *                       'sort' (sort/order, lowercase — To-Dos)
 *  - SEARCH_FIELD       Query DTO free-text field (searchText everywhere)
 *  - DEFAULT_PAGE_SIZE  Page size used when limit() was not called
 *  - QUERY_DEFAULTS     Fields always merged into the query body first (e.g.
 *                       Rocks' required sortField/sortDirection defaults)
 */
abstract class AbstractCollection extends AbstractEntity implements \Iterator, \ArrayAccess, \Countable, \JsonSerializable
{
    protected const REQUIRED_CONSTANTS = ['RESOURCE_CLASS'];

    public const RESOURCE_CLASS = '';
    public const QUERY_VIA = 'query';
    public const QUERY_SHAPE = 'paginated';
    public const PAGINATION_STYLE = 'pageIndex';
    public const SORT_STYLE = 'sortField';
    public const SEARCH_FIELD = 'searchText';
    public const DEFAULT_PAGE_SIZE = 25;
    public const QUERY_DEFAULTS = [];

    /**
     * Absolute page cap for fetchAll() — a hard stop so a server that ignores
     * paging params (or lies about totals) can never hang the process. 'bare'
     * and 'teamMap' envelopes have no totalCount, so without this (and the
     * no-progress guard) termination would rest entirely on the server
     * short-paging. Overridable per collection.
     */
    public const MAX_FETCH_ALL_PAGES = 1000;

    /** @var array<int|string, AbstractResource> Results keyed by resource ID. */
    protected array $data = [];

    /** @var array<string, AbstractResource[]> teamId → resources ('teamMap' shape only). */
    protected array $grouped = [];

    /** @var array<int|string> */
    protected array $iteratorKeys = [];

    protected int $index = 0;

    /** @var class-string<AbstractResource> */
    protected string $resourceClass;

    /** @var array<string, mixed> Flat query DTO filter fields. */
    protected array $whereFields = [];

    protected ?string $searchText = null;

    protected ?string $sortField = null;

    protected ?string $sortDirection = null;

    /** Page in this collection's own style (0-based pageIndex or 1-based page). */
    protected ?int $page = null;

    protected ?int $pageSize = null;

    protected ?int $serverTotalCount = null;

    protected bool $fetchedAll = false;

    public function __construct(null|string|Ninety $connection = null, ?string $resourceClass = null)
    {
        parent::__construct($connection);

        $resolved = $resourceClass ?? $this->resolveMappedResourceClass() ?? static::RESOURCE_CLASS;
        if ($resolved === '' || !is_subclass_of($resolved, AbstractResource::class)) {
            throw new \RuntimeException(
                static::class . ' requires a resource class (constructor arg or RESOURCE_CLASS constant).'
            );
        }
        $this->resourceClass = $resolved;
    }

    /**
     * Resolve this collection's resource class through the `classMap` config,
     * so a host app that overloads a resource (e.g. `EntityMap::overload('issue',
     * MyIssue::class)`) gets its subclass hydrated by the matching collection —
     * including via the `Ninety` facade methods. Falls back to null (→
     * RESOURCE_CLASS) when the collection has no classMap entry, or when the
     * mapped class is not a valid AbstractResource subclass (WARN).
     */
    protected function resolveMappedResourceClass(): ?string
    {
        $entities = Configuration::get('classMap.entity', []);
        if (!is_array($entities)) {
            return null;
        }

        $subclassHit = null;
        foreach ($entities as $entry) {
            if (!is_array($entry) || ($entry['type'] ?? null) !== 'collection') {
                continue;
            }
            $collection = $entry['collection'] ?? null;
            $resourceKey = $entry['resourceKey'] ?? null;
            if (!is_string($collection) || $collection === '' || !is_string($resourceKey)) {
                continue;
            }
            $mapped = EntityMap::resource($resourceKey);
            if (!is_string($mapped) || $mapped === '') {
                continue;
            }
            if ($collection === static::class) {
                $subclassHit = $mapped;
                break;
            }
            if ($subclassHit === null && is_subclass_of(static::class, $collection)) {
                $subclassHit = $mapped;
            }
        }

        if ($subclassHit !== null && !is_subclass_of($subclassHit, AbstractResource::class)) {
            Error::handle(
                ErrorSeverity::WARN,
                static::class . " classMap resource '{$subclassHit}' is not an AbstractResource subclass; "
                    . 'falling back to ' . (static::RESOURCE_CLASS !== '' ? static::RESOURCE_CLASS : '(none)') . '.'
            );
            return null;
        }

        return $subclassHit;
    }

    // ── Fluent Builder Methods ──────────────────────────────────────────

    /**
     * Add a flat filter field to the query DTO (Ninety query DTOs are flat
     * field=value filters — no operators). Enums, DateTimeInterface, and
     * arrays of either are converted for transport. Resource property aliases
     * resolve to their canonical name (e.g. Issues' `interval` →
     * `intervalCode`, the field the query DTO expects).
     */
    public function where(string $field, mixed $value): static
    {
        $field = ($this->resourceClass)::PROP_ALIASES[$field] ?? $field;
        $this->whereFields[$field] = $this->normalizeValue($value);
        return $this;
    }

    /**
     * Free-text search (maps to the domain's SEARCH_FIELD — `searchText`).
     */
    public function search(string $text): static
    {
        $this->searchText = $text;
        return $this;
    }

    /**
     * Sort the results. Field accepts a raw string or a sort-field enum;
     * direction accepts SortDirection or 'ASC'/'DESC' (any case). The
     * per-domain SORT_STYLE decides the DTO field names and value casing.
     */
    public function sort(\BackedEnum|string $field, SortDirection|string $direction = SortDirection::ASC): static
    {
        $this->sortField = $field instanceof \BackedEnum ? (string) $field->value : $field;
        $this->sortDirection = SortDirection::resolve(
            is_string($direction) ? strtoupper($direction) : $direction
        );
        return $this;
    }

    /**
     * Set the page and/or page size for the next fetch(). The page value is
     * in the domain's own style: 0-based for 'pageIndex' domains
     * (Issues/KPIs/Rocks), 1-based for 'page' domains (To-Dos).
     */
    public function limit(?int $page = null, ?int $pageSize = null): static
    {
        if ($page !== null) {
            $this->page = $page;
        }
        if ($pageSize !== null) {
            $this->pageSize = $pageSize;
        }
        return $this;
    }

    // ── Fetch ───────────────────────────────────────────────────────────

    /**
     * Fetch a single page of results (default behavior). Does NOT
     * auto-paginate — use fetchAll() when you explicitly need every record.
     *
     * Results ACCUMULATE across fetch() calls (page 1 + page 2 → combined
     * collection). Call {@see clearResults()} before re-fetching with
     * different filters to avoid mixing result sets.
     */
    public function fetch(): static
    {
        if (!$this->guardConnected()) {
            return $this;
        }

        $response = $this->executeQuery($this->currentPage());

        if ($response->success && $response->body !== null) {
            $items = $this->ingestBody($response->body);
            $this->fetchedAll = count($items) < $this->effectivePageSize();
        }

        $this->iteratorKeys = array_keys($this->data);
        return $this;
    }

    /**
     * Fetch ALL pages by auto-paginating until exhausted. Stops when a page
     * comes back short/empty, or (paginated envelopes) when the server's
     * totalCount is reached. GET-style collections (Teams) have no paging —
     * one request returns everything.
     *
     * Use with care on large datasets — this can spend real rate-limit budget.
     */
    public function fetchAll(): static
    {
        if (!$this->guardConnected()) {
            return $this;
        }
        if (static::QUERY_VIA === 'get') {
            // GET-style lists (Teams) have no paging — one request is everything.
            $this->fetch();
            $this->fetchedAll = true;
            $this->iteratorKeys = array_keys($this->data);
            return $this;
        }

        $page = $this->currentPage();
        $pageSize = $this->effectivePageSize();
        $pagesFetched = 0;

        do {
            $response = $this->executeQuery($page);
            if (!$response->success || $response->body === null) {
                break;
            }

            $countBefore = count($this->data);
            $items = $this->ingestBody($response->body);
            $page++;
            $pagesFetched++;

            // No-progress guard: results are keyed by ID, so a server that
            // repeats the same full page (ignored/capped paging params) adds
            // zero new rows — break instead of looping forever.
            $noProgress = count($items) > 0 && count($this->data) === $countBefore;

            $exhausted = count($items) < $pageSize
                || count($items) === 0
                || $noProgress
                || ($this->serverTotalCount !== null && count($this->data) >= $this->serverTotalCount);

            if (!$exhausted && $pagesFetched >= static::MAX_FETCH_ALL_PAGES) {
                Error::handle(
                    ErrorSeverity::WARN,
                    static::class . '::fetchAll() stopped at the MAX_FETCH_ALL_PAGES cap ('
                        . static::MAX_FETCH_ALL_PAGES . ') — result set may be truncated.'
                );
                break;
            }
            if ($noProgress) {
                Error::handle(
                    ErrorSeverity::WARN,
                    static::class . '::fetchAll() stopped: the server returned a page with no new records '
                        . '(paging parameters may be unsupported for this endpoint).'
                );
            }
        } while (!$exhausted);

        $this->fetchedAll = true;
        $this->iteratorKeys = array_keys($this->data);
        return $this;
    }

    // ── Query Assembly ──────────────────────────────────────────────────

    /**
     * Build the POST query DTO body for a given page (in this collection's
     * own pagination style).
     */
    public function buildQueryBody(?int $pageOverride = null): array
    {
        $body = array_merge(static::QUERY_DEFAULTS, $this->whereFields);

        if ($this->searchText !== null) {
            $body[static::SEARCH_FIELD] = $this->searchText;
        }

        if ($this->sortField !== null) {
            if (static::SORT_STYLE === 'sort') {
                $body['sort'] = $this->sortField;
                $body['order'] = strtolower($this->sortDirection ?? SortDirection::ASC->value);
            } else {
                $body['sortField'] = $this->sortField;
                $body['sortDirection'] = $this->sortDirection ?? SortDirection::ASC->value;
            }
        }

        $pageField = static::PAGINATION_STYLE === 'page' ? 'page' : 'pageIndex';
        $body[$pageField] = $pageOverride ?? $this->currentPage();
        $body['pageSize'] = $this->effectivePageSize();

        return $body;
    }

    protected function executeQuery(int $page): \Jcolombo\NinetyApiPhp\Utility\RequestResponse
    {
        if (static::QUERY_VIA === 'get') {
            return Request::custom($this->connection, HttpMethod::GET, $this->apiPath());
        }
        return Request::query($this->connection, $this->apiPath(), $this->buildQueryBody($page));
    }

    /**
     * Unwrap a response body per QUERY_SHAPE, hydrate resources into the
     * collection, and return the raw item list ingested (for paging math).
     *
     * @return array[] The raw item arrays taken from this response
     */
    protected function ingestBody(array $body): array
    {
        $items = [];

        if (static::QUERY_SHAPE === 'teamMap') {
            foreach ($body as $teamId => $teamItems) {
                if (!is_array($teamItems)) {
                    Error::handle(
                        ErrorSeverity::WARN,
                        static::class . ": teamMap response value for team '{$teamId}' is not an array; skipping."
                    );
                    continue;
                }
                // Preserve empty teams in the grouping — "team exists, zero
                // rocks" is meaningful and distinct from "team absent".
                $this->grouped[(string) $teamId] ??= [];
                foreach ($teamItems as $itemData) {
                    if (!is_array($itemData)) {
                        continue;
                    }
                    $resource = $this->addResource($itemData);
                    $this->grouped[(string) $teamId][] = $resource;
                    $items[] = $itemData;
                }
            }
            return $items;
        }

        if (static::QUERY_SHAPE === 'paginated') {
            $items = isset($body['items']) && is_array($body['items']) ? $body['items'] : [];
            if (isset($body['totalCount']) && is_numeric($body['totalCount'])) {
                $this->serverTotalCount = (int) $body['totalCount'];
            }
        } else { // 'bare'
            $items = array_is_list($body) ? $body : [];
            if (!array_is_list($body)) {
                Error::handle(
                    ErrorSeverity::WARN,
                    static::class . ' expected a bare JSON array response; got an object.'
                );
            }
        }

        foreach ($items as $itemData) {
            if (is_array($itemData)) {
                $this->addResource($itemData);
            }
        }

        return $items;
    }

    protected function addResource(array $itemData): AbstractResource
    {
        /** @var AbstractResource $resource */
        $resource = new $this->resourceClass($this->connection);
        $resource->hydrate($itemData);

        $id = $resource->id();
        if ($id !== null) {
            $this->data[$id] = $resource;
        } else {
            $this->data[] = $resource;
        }

        return $resource;
    }

    public function apiPath(): string
    {
        return ($this->resourceClass)::API_PATH;
    }

    /**
     * Current page clamped to the domain's floor (0-based pageIndex domains,
     * 1-based page domains) — a negative/zero page from limit() can't produce
     * an invalid request.
     */
    protected function currentPage(): int
    {
        $floor = static::PAGINATION_STYLE === 'page' ? 1 : 0;
        return max($floor, $this->page ?? $floor);
    }

    /**
     * Page size clamped to >= 1 — a zero/negative size would make fetchAll()'s
     * short-page exhaustion check (`count($items) < $pageSize`) permanently
     * false, i.e. an infinite loop.
     */
    protected function effectivePageSize(): int
    {
        return max(1, $this->pageSize ?? static::DEFAULT_PAGE_SIZE);
    }

    /**
     * Drop all fetched results (and result-derived state) while keeping the
     * filter/sort/paging builder intact. Use before re-fetching with changed
     * filters so old and new result sets don't mix.
     */
    public function clearResults(): static
    {
        $this->data = [];
        $this->grouped = [];
        $this->iteratorKeys = [];
        $this->index = 0;
        $this->serverTotalCount = null;
        $this->fetchedAll = false;
        return $this;
    }

    /**
     * FATAL (and skip the network call) when no connection is bound.
     */
    protected function guardConnected(): bool
    {
        if ($this->connection !== null) {
            return true;
        }
        Error::handle(
            ErrorSeverity::FATAL,
            static::class . ': no connection bound — construct with a Ninety instance'
        );
        return false;
    }

    // ── Value Normalization ─────────────────────────────────────────────

    protected function normalizeValue(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn (mixed $v): mixed => $this->normalizeValue($v), $value);
        }
        return Converter::convertForRequest($value, 'mixed');
    }

    // ── Output Methods ──────────────────────────────────────────────────

    /** Results keyed by resource ID. */
    public function raw(): array
    {
        return $this->data;
    }

    /** First result, if any. */
    public function first(): ?AbstractResource
    {
        $key = array_key_first($this->data);
        return $key === null ? null : $this->data[$key];
    }

    /** Extract one property from every result (keyed by resource ID). */
    public function flatten(string $property): array
    {
        return array_map(fn (AbstractResource $r): mixed => $r->get($property), $this->data);
    }

    /**
     * Results grouped by team ID. Populated only for 'teamMap' responses
     * (Rocks); other shapes return an empty array.
     *
     * @return array<string, AbstractResource[]>
     */
    public function groupedByTeam(): array
    {
        return $this->grouped;
    }

    /**
     * Total record count: the server-reported total for paginated envelopes,
     * otherwise the number of records currently in the collection.
     */
    public function totalCount(): int
    {
        return $this->serverTotalCount ?? count($this->data);
    }

    public function hasFetchedAll(): bool
    {
        return $this->fetchedAll;
    }

    // ── Iterator ────────────────────────────────────────────────────────

    public function current(): AbstractResource
    {
        return $this->data[$this->iteratorKeys[$this->index]];
    }

    public function key(): int|string
    {
        return $this->iteratorKeys[$this->index];
    }

    public function next(): void
    {
        $this->index++;
    }

    public function rewind(): void
    {
        $this->index = 0;
    }

    public function valid(): bool
    {
        return $this->index < count($this->iteratorKeys);
    }

    // ── ArrayAccess ─────────────────────────────────────────────────────

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->data[$offset]);
    }

    public function offsetGet(mixed $offset): AbstractResource
    {
        return $this->data[$offset];
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        if ($offset === null) {
            $this->data[] = $value;
        } else {
            $this->data[$offset] = $value;
        }
        $this->iteratorKeys = array_keys($this->data);
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->data[$offset]);
        $this->iteratorKeys = array_keys($this->data);
    }

    // ── Countable ───────────────────────────────────────────────────────

    public function count(): int
    {
        return count($this->data);
    }

    // ── JsonSerializable ────────────────────────────────────────────────

    public function jsonSerialize(): array
    {
        return array_values(array_map(fn (AbstractResource $r): array => $r->toArray(), $this->data));
    }
}
