<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Enum;

/**
 * Fiscal quarter a Rock is due in. Required on Rock create.
 */
enum RockQuarter: string
{
    use ResolvesValue;

    case Q1 = 'Q1';
    case Q2 = 'Q2';
    case Q3 = 'Q3';
    case Q4 = 'Q4';
    case NONE = 'None';
}
