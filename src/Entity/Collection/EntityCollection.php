<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity\Collection;

use Jcolombo\NinetyApiPhp\Entity\AbstractCollection;

/**
 * Generic fallback collection (the configured `classMap.defaultCollection`).
 *
 * Carries no domain constants of its own — construct it with an explicit
 * resource class:
 *
 *   $collection = new EntityCollection($ninety, SomeResource::class);
 *
 * Uses the SDK-wide defaults: POST `…/query`, paginated envelope,
 * 0-based pageIndex/pageSize, UPPERCASE sortField/sortDirection.
 */
class EntityCollection extends AbstractCollection
{
    /**
     * The generic collection has no RESOURCE_CLASS of its own — the resource
     * comes in through the constructor — so the devMode required-constant
     * check does not apply here.
     */
    protected const REQUIRED_CONSTANTS = [];
}
