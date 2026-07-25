<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Enum;

/**
 * Sortable fields for POST /rocks/query (`sortField` — required by the API;
 * the SDK defaults it so callers can query without boilerplate).
 */
enum RockSortField: string
{
    use ResolvesValue;

    case TITLE = 'title';
    case STATUS_CODE = 'statusCode';
    case DUE_DATE = 'dueDate';
    case COMPLETED_DATE = 'completedDate';
    case OWNER = 'owner';
    case TEAM = 'team';
    case DUE_DATE_QUARTER = 'dueDateQuarter';
}
