<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Enum;

/**
 * Sortable fields for POST /scorecard/kpis/query (`sortField`).
 */
enum KpiSortField: string
{
    use ResolvesValue;

    case ID = 'id';
    case OWNER = 'owner';
    case TITLE = 'title';
}
