<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Support;

/**
 * Test resource that only supports fetch (User-style read-only domain).
 */
class StubFetchOnlyWidget extends StubWidget
{
    public const LABEL = 'FetchOnlyWidget';
    public const SUPPORTS = ['fetch'];
}
