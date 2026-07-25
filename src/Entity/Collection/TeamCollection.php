<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity\Collection;

use Jcolombo\NinetyApiPhp\Entity\AbstractCollection;
use Jcolombo\NinetyApiPhp\Entity\Resource\Team;

/**
 * Teams collection — GET /teams (the only Teams endpoint in the API).
 *
 * Plain GET returning a bare JSON array of TeamResponseDTO `{id, name}`.
 * No query DTO exists: where()/search()/sort()/limit() have no server-side
 * effect here, and fetchAll() is a single request (no paging).
 */
class TeamCollection extends AbstractCollection
{
    public const RESOURCE_CLASS = Team::class;
    public const QUERY_VIA = 'get';
    public const QUERY_SHAPE = 'bare';
}
