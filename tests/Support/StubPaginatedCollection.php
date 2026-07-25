<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Support;

use Jcolombo\NinetyApiPhp\Entity\AbstractCollection;

/**
 * Issues/KPIs-style collection: POST query, paginated envelope, 0-based
 * pageIndex, sortField/sortDirection.
 */
class StubPaginatedCollection extends AbstractCollection
{
    public const RESOURCE_CLASS = StubItem::class;
    public const DEFAULT_PAGE_SIZE = 2;
}
