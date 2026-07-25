<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Enum;

/**
 * Rock visibility level. Required on Rock create; also a /rocks/query filter.
 */
enum RockLevelCode: string
{
    use ResolvesValue;

    case USER = 'USER';
    case COMPANY_AND_DEPARTMENT = 'COMPANY_AND_DEPARTMENT';
    case COMPANY = 'COMPANY';
    case DEPARTMENT = 'DEPARTMENT';
}
