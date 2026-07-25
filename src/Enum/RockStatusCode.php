<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Enum;

/**
 * Rock status. Required on Rock create; also a /rocks/query filter.
 */
enum RockStatusCode: string
{
    use ResolvesValue;

    case OFF_TRACK = 'OFF_TRACK';
    case ON_TRACK = 'ON_TRACK';
    case DONE = 'DONE';
    case CANCELED = 'CANCELED';
}
