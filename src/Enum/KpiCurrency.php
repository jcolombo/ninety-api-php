<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Enum;

/**
 * Currency code attached to currency-unit KPIs (Measurables).
 */
enum KpiCurrency: string
{
    use ResolvesValue;

    case USD = 'USD';
    case AUD = 'AUD';
    case CAD = 'CAD';
    case EUR = 'EUR';
    case GBP = 'GBP';
}
