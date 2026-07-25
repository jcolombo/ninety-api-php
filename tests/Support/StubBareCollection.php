<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Support;

use Jcolombo\NinetyApiPhp\Entity\AbstractCollection;

/**
 * To-Dos-style collection: POST query, bare-array response, 1-based page,
 * lowercase sort/order.
 */
class StubBareCollection extends AbstractCollection
{
    public const RESOURCE_CLASS = StubItem::class;
    public const QUERY_SHAPE = 'bare';
    public const PAGINATION_STYLE = 'page';
    public const SORT_STYLE = 'sort';
    public const DEFAULT_PAGE_SIZE = 2;
}
