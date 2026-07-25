<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Enum;

/**
 * Scorecard KPI (Measurable) lifecycle type.
 */
enum KpiType: string
{
    use ResolvesValue;

    case ACTIVE = 'active';
    case ARCHIVED = 'archived';
}
