<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Enum;

/**
 * Scorecard KPI (Measurable) period interval.
 */
enum PeriodInterval: string
{
    use ResolvesValue;

    case WEEKLY = 'weekly';
    case MONTHLY = 'monthly';
    case QUARTERLY = 'quarterly';
    case ANNUAL = 'annual';
}
