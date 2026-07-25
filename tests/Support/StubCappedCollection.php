<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Support;

/**
 * Bare-shape collection with a tiny fetchAll() page cap, for exercising the
 * MAX_FETCH_ALL_PAGES hard stop without queueing a thousand responses.
 */
class StubCappedCollection extends StubBareCollection
{
    public const MAX_FETCH_ALL_PAGES = 2;
}
