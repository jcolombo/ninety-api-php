<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Support;

use Jcolombo\NinetyApiPhp\Entity\AbstractCollection;

/**
 * Teams-style collection: plain GET list (no query endpoint), bare-array
 * response, no pagination.
 */
class StubGetCollection extends AbstractCollection
{
    public const RESOURCE_CLASS = StubItem::class;
    public const QUERY_VIA = 'get';
    public const QUERY_SHAPE = 'bare';
}
