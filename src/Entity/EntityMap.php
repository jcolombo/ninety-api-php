<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity;

use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Utility\Error;
use Jcolombo\NinetyApiPhp\Utility\ErrorSeverity;

/**
 * Runtime lookup / substitution layer over the `classMap.entity` config.
 *
 * Host apps can point any entity key at their own AbstractResource /
 * AbstractCollection subclasses — either statically in their config overlay
 * or at runtime via {@see overload()}.
 */
class EntityMap
{
    /**
     * Get a resource class FQCN from its singular key (e.g. 'issue').
     */
    public static function resource(string $key): ?string
    {
        $entry = Configuration::get("classMap.entity.{$key}");
        if ($entry === null || ($entry['type'] ?? null) !== 'resource') {
            return null;
        }
        return $entry['resource'] ?? null;
    }

    /**
     * Get a collection class FQCN from its plural key (e.g. 'issues').
     * An entry of `true` resolves to the configured default collection.
     */
    public static function collection(string $key): ?string
    {
        $entry = Configuration::get("classMap.entity.{$key}");
        if ($entry === null || ($entry['type'] ?? null) !== 'collection') {
            return null;
        }
        $collection = $entry['collection'] ?? null;
        if ($collection === true) {
            return Configuration::get('classMap.defaultCollection');
        }
        return $collection;
    }

    /**
     * Get a full entity config entry by key (singular or plural).
     */
    public static function entity(string $key): ?array
    {
        $entry = Configuration::get("classMap.entity.{$key}");
        return is_array($entry) ? $entry : null;
    }

    /**
     * Check if a key exists in classMap.entity.
     */
    public static function exists(string $key): bool
    {
        return Configuration::has("classMap.entity.{$key}");
    }

    /**
     * All registered keys from classMap.entity.
     *
     * @return string[]
     */
    public static function mapKeys(): array
    {
        $entities = Configuration::get('classMap.entity', []);
        return is_array($entities) ? array_keys($entities) : [];
    }

    /**
     * Reverse lookup: resource FQCN → singular config key. Walks up the
     * class's parents so an app subclass (registered or not) still resolves
     * to its base resource's key — e.g. `MyIssue extends Issue` maps to
     * 'issue' even when only `Issue` is in the classMap.
     */
    public static function extractKey(string $className): ?string
    {
        $allEntities = Configuration::get('classMap.entity', []);
        if (!is_array($allEntities)) {
            return null;
        }

        $parents = class_exists($className) ? (class_parents($className) ?: []) : [];
        $candidates = [$className, ...array_values($parents)];
        foreach ($candidates as $candidate) {
            foreach ($allEntities as $key => $entry) {
                if (($entry['type'] ?? null) === 'resource' && ($entry['resource'] ?? null) === $candidate) {
                    return $key;
                }
            }
        }
        return null;
    }

    /**
     * Replace a resource or collection class at runtime. In devMode the
     * substitute must subclass the matching abstract or the overload is
     * rejected with a WARN.
     */
    public static function overload(string $key, string $className, string $type = 'resource'): void
    {
        if (Configuration::get('devMode')) {
            if ($type === 'resource' && !is_subclass_of($className, AbstractResource::class)) {
                Error::handle(
                    ErrorSeverity::WARN,
                    "EntityMap overload: {$className} is not a subclass of AbstractResource"
                );
                return;
            }
            if ($type === 'collection' && !is_subclass_of($className, AbstractCollection::class)) {
                Error::handle(
                    ErrorSeverity::WARN,
                    "EntityMap overload: {$className} is not a subclass of AbstractCollection"
                );
                return;
            }
        }

        Configuration::set("classMap.entity.{$key}.{$type}", $className);
    }
}
