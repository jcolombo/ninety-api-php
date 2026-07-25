<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity;

use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Ninety;
use Jcolombo\NinetyApiPhp\Utility\Error;
use Jcolombo\NinetyApiPhp\Utility\ErrorSeverity;

/**
 * Shared base for resources and collections: connection binding, optional
 * parent context (sub-resource paths), and devMode constant validation.
 */
abstract class AbstractEntity
{
    /** @var string[] Constant names child classes must define (devMode check). */
    protected const REQUIRED_CONSTANTS = [];

    protected ?Ninety $connection = null;

    /** @var ?array{entity: string, id: string} */
    protected ?array $parentContext = null;

    public function __construct(null|string|Ninety|array $connection = null)
    {
        if ($connection instanceof Ninety) {
            $this->connection = $connection;
        } elseif (is_string($connection)) {
            // Reserved for connection key lookup
            $this->connection = null;
        } elseif (is_array($connection)) {
            // Reserved for config-based construction
            $this->connection = null;
        }

        $this->validateConstants();
    }

    public static function new(null|string|Ninety $connection = null): static
    {
        return new static($connection);
    }

    /**
     * Build the collection bound to this resource class (via EntityMap /
     * classMap so host apps can substitute subclasses).
     */
    public static function list(null|string|Ninety $connection = null): AbstractCollection
    {
        $resourceKey = EntityMap::extractKey(static::class);
        if ($resourceKey === null) {
            throw new \RuntimeException('Cannot find EntityMap key for class: ' . static::class);
        }

        $entityConfig = EntityMap::entity($resourceKey);
        if ($entityConfig === null || empty($entityConfig['collectionKey'])) {
            throw new \RuntimeException('No collection is available for: ' . $resourceKey);
        }

        $collectionClass = EntityMap::collection($entityConfig['collectionKey']);
        if ($collectionClass === null) {
            $collectionClass = Configuration::get('classMap.defaultCollection');
        }

        $resolvedConnection = $connection instanceof Ninety ? $connection : null;

        return new $collectionClass($resolvedConnection, static::class);
    }

    public function getConnection(): ?Ninety
    {
        return $this->connection;
    }

    public function setParentContext(string $parentEntity, string $parentId): static
    {
        $this->parentContext = ['entity' => $parentEntity, 'id' => $parentId];
        return $this;
    }

    /** @return ?array{entity: string, id: string} */
    public function getParentContext(): ?array
    {
        return $this->parentContext;
    }

    public function hasParentContext(): bool
    {
        return $this->parentContext !== null;
    }

    public function getParentPath(): ?string
    {
        if ($this->parentContext === null) {
            return null;
        }
        return $this->parentContext['entity'] . '/' . $this->parentContext['id'];
    }

    /**
     * devMode self-check: every REQUIRED_CONSTANTS entry must be overridden
     * with a real value. The abstracts declare empty-string placeholders for
     * static analysis, so "still the placeholder" — not `defined()` (always
     * true through inheritance) — is the signal that a subclass forgot one.
     * Empty arrays are legitimate values (e.g. a resource with no
     * REQUIRED_CREATE fields) and are not flagged.
     */
    protected function validateConstants(): void
    {
        if (!Configuration::get('devMode')) {
            return;
        }

        foreach (static::REQUIRED_CONSTANTS as $name) {
            $value = constant(static::class . '::' . $name);
            if (is_string($value) && trim($value) === '') {
                Error::handle(
                    ErrorSeverity::WARN,
                    'Required constant ' . $name . ' on ' . static::class
                        . ' is empty — the subclass must override it.'
                );
            }
        }
    }
}
