<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Support;

use Jcolombo\NinetyApiPhp\Entity\AbstractCollection;

/**
 * Rocks-style collection: POST query, teamId-keyed map response, required
 * sort defaults always present in the query body.
 */
class StubTeamMapCollection extends AbstractCollection
{
    public const RESOURCE_CLASS = StubWidget::class;
    public const QUERY_SHAPE = 'teamMap';
    public const DEFAULT_PAGE_SIZE = 4;
    public const QUERY_DEFAULTS = [
        'sortField' => 'dueDate',
        'sortDirection' => 'DESC',
    ];
}
