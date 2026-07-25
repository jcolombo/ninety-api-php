<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Enum;

/**
 * Scorecard KPI (Measurable) unit of measure.
 */
enum KpiUnit: string
{
    use ResolvesValue;

    case NUMBER = 'number';
    case PERCENTAGE = 'percentage';
    case YESNO = 'yesno';
    case TIME = 'time';
    case DOLLAR = 'dollar';
    case EURO = 'euro';
    case POUND = 'pound';
}
