<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity;

use Jcolombo\NinetyApiPhp\Request;
use Jcolombo\NinetyApiPhp\Utility\Converter;
use Jcolombo\NinetyApiPhp\Utility\Error;
use Jcolombo\NinetyApiPhp\Utility\ErrorSeverity;

/**
 * Base class for a single Ninety API resource (Issue, Todo, Rock, …).
 *
 * Child classes declare their API surface through public constants:
 *  - LABEL           Human-readable name used in error messages
 *  - API_PATH        Path relative to the API base (e.g. "issues", "scorecard/kpis")
 *  - ID_FIELD        Response identifier field — `id` for most domains, `_id`
 *                    for Rocks / Milestones / KPIs (Mongo ObjectId strings)
 *  - SUPPORTS        Which of fetch|create|update|delete the API actually
 *                    exposes (e.g. Milestones have no delete, Users are
 *                    fetch-only) — unsupported calls dispatch a FATAL error
 *                    and never hit the network
 *  - REQUIRED_CREATE Fields required by the create DTO (missing ones WARN)
 *  - READONLY        Server-managed fields never sent in payloads
 *  - CREATEONLY      Fields accepted on create but not update
 *  - UPDATEONLY      Fields accepted on update but not create (per swagger
 *                    some fields exist only in the Update DTO — e.g.
 *                    Issue.completed, Rock.archived)
 *  - PROP_TYPES      Property type map driving hydration coercion, including
 *                    `enum:FQCN` backed-enum types
 *  - PROP_ALIASES    Caller-facing property aliases → canonical prop name
 *                    (e.g. Issues accept `interval` for `intervalCode`)
 *  - OUTBOUND_ALIASES Canonical prop name → wire field name used in
 *                    create/update payloads (e.g. Issues store the response
 *                    field `intervalCode` but must SEND `interval`)
 */
abstract class AbstractResource extends AbstractEntity
{
    protected const REQUIRED_CONSTANTS = [
        'LABEL', 'API_PATH', 'ID_FIELD', 'REQUIRED_CREATE',
        'READONLY', 'CREATEONLY', 'PROP_TYPES',
    ];

    // Defaults for static analysis — child classes MUST override these
    public const LABEL = '';
    public const API_PATH = '';
    public const ID_FIELD = 'id';
    public const SUPPORTS = ['fetch', 'create', 'update', 'delete'];
    public const REQUIRED_CREATE = [];
    public const READONLY = [];
    public const CREATEONLY = [];
    public const UPDATEONLY = [];
    public const PROP_TYPES = [];
    public const PROP_ALIASES = [];
    public const OUTBOUND_ALIASES = [];

    /** @var array<string, mixed> Current property values. */
    protected array $props = [];

    /** @var array<string, mixed> Snapshot of props as last hydrated. */
    protected array $loaded = [];

    /** @var array<string, mixed> Response fields not declared in PROP_TYPES. */
    protected array $unlisted = [];

    protected ?string $id = null;

    // ── CRUD Methods ────────────────────────────────────────────────────

    /**
     * GET a single resource by ID.
     *
     * @param array<string, mixed> $query URL query-string parameters
     */
    public function fetch(string $id, array $query = []): static
    {
        if (!$this->guardSupported('fetch') || !$this->guardConnected('fetch')) {
            return $this;
        }

        $response = Request::fetch($this->connection, static::API_PATH, $id, $query);

        if ($response->success && $response->body !== null) {
            $this->hydrate($this->extractEntityData($response->body) ?? []);
        }

        return $this;
    }

    /**
     * POST a new resource from the currently set properties.
     */
    public function create(): static
    {
        if (!$this->guardSupported('create') || !$this->guardConnected('create')) {
            return $this;
        }

        // Validate required fields (warn, don't block — API is the validator)
        foreach (static::REQUIRED_CREATE as $field) {
            if (!isset($this->props[$field])) {
                Error::handle(
                    ErrorSeverity::WARN,
                    static::LABEL . " create: missing required field '{$field}'"
                );
            }
        }

        $response = Request::create($this->connection, static::API_PATH, $this->buildCreatePayload());

        if ($response->success && $response->body !== null) {
            $this->handleCreateResponse($response->body);
        }

        return $this;
    }

    /**
     * PATCH changed fields only (no-op when nothing is dirty).
     */
    public function update(): static
    {
        if (!$this->guardSupported('update') || !$this->guardConnected('update')) {
            return $this;
        }

        $dirty = $this->getDirty();
        if (empty($dirty) || $this->id === null) {
            if ($this->id === null) {
                Error::handle(ErrorSeverity::WARN, static::LABEL . ' update: no ID set (fetch or create first)');
            }
            return $this;
        }

        $writableData = $this->getWritableData(false);
        $dirtyData = $this->applyOutboundAliases(array_intersect_key($writableData, array_flip($dirty)));

        $response = Request::update($this->connection, static::API_PATH, $this->id, $dirtyData);

        if ($response->success && $response->body !== null) {
            $this->hydrate($this->extractEntityData($response->body) ?? []);
        }

        return $this;
    }

    /**
     * DELETE this resource by its current ID.
     *
     * Most Ninety deletes return 204 (empty body); Rocks return 200 with the
     * deleted entity — when a body comes back it is hydrated so the deleted
     * state remains readable.
     */
    public function delete(): bool
    {
        if (!$this->guardSupported('delete') || !$this->guardConnected('delete')) {
            return false;
        }
        if ($this->id === null) {
            Error::handle(ErrorSeverity::WARN, static::LABEL . ' delete: no ID set');
            return false;
        }

        $response = Request::delete($this->connection, static::API_PATH, $this->id);

        if ($response->success && $response->body !== null) {
            $this->hydrate($this->extractEntityData($response->body) ?? []);
        }

        return $response->success;
    }

    // ── Property Access ─────────────────────────────────────────────────

    public function set(string $property, mixed $value): static
    {
        $property = $this->resolveProperty($property);
        $this->props[$property] = $this->wash($property, $value);
        return $this;
    }

    public function get(string $property): mixed
    {
        return $this->props[$this->resolveProperty($property)] ?? null;
    }

    /** The resource identifier (value of the ID_FIELD property), if known. */
    public function id(): ?string
    {
        return $this->id;
    }

    /** Response fields the SDK does not (yet) declare in PROP_TYPES. */
    public function getUnlisted(): array
    {
        return $this->unlisted;
    }

    public function __set(string $name, mixed $value): void
    {
        $this->set($name, $value);
    }

    public function __get(string $name): mixed
    {
        return $this->get($name);
    }

    public function __isset(string $name): bool
    {
        return isset($this->props[$this->resolveProperty($name)]);
    }

    // ── State Methods ───────────────────────────────────────────────────

    /**
     * Type-coerce a value according to PROP_TYPES (enum-aware — `enum:FQCN`
     * types accept enum instances or raw strings).
     */
    protected function wash(string $property, mixed $value): mixed
    {
        $propTypes = static::PROP_TYPES;
        if (!isset($propTypes[$property])) {
            return $value;
        }
        return Converter::convertToPhpValue($value, $propTypes[$property]);
    }

    /**
     * Reset all state to empty.
     */
    public function clear(): static
    {
        $this->props = [];
        $this->loaded = [];
        $this->unlisted = [];
        $this->id = null;
        return $this;
    }

    /**
     * Check if any (or one specific) property changed since the last hydrate.
     */
    public function isDirty(?string $property = null): bool
    {
        if ($property !== null) {
            $property = $this->resolveProperty($property);
            $currentValue = $this->props[$property] ?? null;
            $loadedValue = $this->loaded[$property] ?? null;
            return $this->valuesDiffer($currentValue, $loadedValue);
        }

        return !empty($this->getDirty());
    }

    /**
     * Property names that differ from the last hydrated snapshot.
     *
     * @return string[]
     */
    public function getDirty(): array
    {
        $dirty = [];
        foreach ($this->props as $key => $value) {
            if (!array_key_exists($key, $this->loaded) || $this->valuesDiffer($value, $this->loaded[$key])) {
                $dirty[] = $key;
            }
        }
        return $dirty;
    }

    /**
     * Dirty comparison: strict (!==) for scalars/arrays, value-based (!=) when
     * both sides are objects of the same class — so setting a NEW
     * DateTimeImmutable carrying the SAME timestamp as the loaded value does
     * not flag the property dirty (loose object comparison checks property
     * values; for DateTimeImmutable that is the point in time).
     */
    protected function valuesDiffer(mixed $a, mixed $b): bool
    {
        if (is_object($a) && is_object($b) && $a::class === $b::class) {
            return $a != $b;
        }
        return $a !== $b;
    }

    // ── Serialization ───────────────────────────────────────────────────

    /**
     * Populate properties from API response data. Declared PROP_TYPES fields
     * (plus the ID field) are washed into props; everything else is kept
     * raw in the unlisted bucket.
     */
    public function hydrate(array $data): void
    {
        $propTypes = static::PROP_TYPES;
        foreach ($data as $key => $value) {
            if ($key === static::ID_FIELD || isset($propTypes[$key])) {
                $this->props[$key] = $this->wash($key, $value);
            } else {
                $this->unlisted[$key] = $value;
            }
        }
        $idValue = $this->props[static::ID_FIELD] ?? null;
        $this->id = $idValue !== null ? (string) $idValue : null;
        $this->loaded = $this->props;
    }

    public function toArray(): array
    {
        return $this->props;
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR);
    }

    /**
     * Build a request body from props, respecting READONLY / CREATEONLY /
     * UPDATEONLY and converting enums / dates for transport. The ID field is
     * never sent.
     */
    protected function getWritableData(bool $isCreate = false): array
    {
        $data = [];
        foreach ($this->props as $key => $value) {
            if ($key === static::ID_FIELD) {
                continue;
            }
            if (in_array($key, static::READONLY, true)) {
                continue;
            }
            if (!$isCreate && in_array($key, static::CREATEONLY, true)) {
                continue;
            }
            if ($isCreate && in_array($key, static::UPDATEONLY, true)) {
                continue;
            }
            $propType = static::PROP_TYPES[$key] ?? null;
            $data[$key] = $propType !== null
                ? Converter::convertForRequest($value, $propType)
                : Converter::convertForRequest($value, 'mixed');
        }
        return $data;
    }

    // ── Hooks (overridable per resource) ────────────────────────────────

    /**
     * The create request body. Overridden where the API wraps the payload
     * (e.g. Rocks: `{rock: {...}, addCreatorToFollowersList}`).
     */
    protected function buildCreatePayload(): array
    {
        return $this->applyOutboundAliases($this->getWritableData(true));
    }

    /**
     * Hydrate this entity from a successful create response body. Overridden
     * where the API returns a list (e.g. Rock create's 201 → Rock[] — the
     * override keeps the full batch accessible).
     */
    protected function handleCreateResponse(array $body): void
    {
        $this->hydrate($this->extractEntityData($body) ?? []);
    }

    /**
     * Resolve a caller-facing alias (PROP_ALIASES) into its canonical
     * property name. Non-aliased names pass through untouched.
     */
    protected function resolveProperty(string $property): string
    {
        return static::PROP_ALIASES[$property] ?? $property;
    }

    /**
     * Rename canonical prop names to their wire field names (OUTBOUND_ALIASES)
     * in an outgoing payload — e.g. Issues store `intervalCode` (the response
     * field) but the create/update DTOs expect `interval`.
     */
    protected function applyOutboundAliases(array $data): array
    {
        foreach (static::OUTBOUND_ALIASES as $prop => $wireField) {
            if (array_key_exists($prop, $data)) {
                $data[$wireField] = $data[$prop];
                unset($data[$prop]);
            }
        }
        return $data;
    }

    /**
     * Pull the single-entity data out of a response body. Ninety returns bare
     * objects for most operations; list-shaped bodies (e.g. Rock create's
     * 201 → array of Rocks) yield their first element.
     */
    protected function extractEntityData(?array $body): ?array
    {
        if ($body === null) {
            return null;
        }
        if (array_is_list($body)) {
            $first = $body[0] ?? null;
            return is_array($first) ? $first : null;
        }
        return $body;
    }

    /**
     * Guard an operation against the SUPPORTS list. Unsupported operations
     * dispatch a FATAL error (the Ninety API has no such endpoint) and the
     * caller returns without any network activity.
     */
    protected function guardSupported(string $operation): bool
    {
        if (in_array($operation, static::SUPPORTS, true)) {
            return true;
        }
        Error::handle(
            ErrorSeverity::FATAL,
            static::LABEL . " does not support {$operation}() — the Ninety API exposes no such endpoint"
        );
        return false;
    }

    /**
     * Guard an operation against a missing connection binding — a clear FATAL
     * beats the TypeError that would otherwise surface deep in Request.
     */
    protected function guardConnected(string $operation): bool
    {
        if ($this->connection !== null) {
            return true;
        }
        Error::handle(
            ErrorSeverity::FATAL,
            static::LABEL . " {$operation}: no connection bound — construct with a Ninety instance (e.g. new " .
                static::class . '(Ninety::connect($token)))'
        );
        return false;
    }
}
