<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity\Collection;

use Jcolombo\NinetyApiPhp\Entity\AbstractCollection;
use Jcolombo\NinetyApiPhp\Entity\Resource\Rock;

/**
 * Rocks query collection — POST /rocks/query (GetRocksQueryDTO).
 *
 * Response shape: an object **keyed by teamId** → RockResponseDTO[] (no
 * envelope). The collection flattens every team's Rocks into one iterable
 * set and preserves the grouping via {@see groupedByTeam()}.
 *
 * The query DTO REQUIRES `sortField`, `sortDirection`, `pageSize`, and
 * `pageIndex` — the SDK supplies the API's documented defaults
 * (dueDate / DESC via QUERY_DEFAULTS, page 0 sized DEFAULT_PAGE_SIZE) so
 * callers can query without boilerplate. `pageSize` max is 200 (API cap).
 *
 * Query DTO filters (use {@see where()}): `teamId`, `userId`, `statusCode`
 * (RockStatusCode), `levelCode` (RockLevelCode), `futureScope` (RockFutureScope
 * or the query-only literal `'all'`), `archived` (bool), `includeRockGoals`
 * (bool — embeds linked goals), `userIds` (comma-separated string).
 * Free text: `searchText` (title or description) via {@see search()}.
 */
class RockCollection extends AbstractCollection
{
    public const RESOURCE_CLASS = Rock::class;
    public const QUERY_VIA = 'query';
    public const QUERY_SHAPE = 'teamMap';
    public const PAGINATION_STYLE = 'pageIndex';
    public const SORT_STYLE = 'sortField';
    public const DEFAULT_PAGE_SIZE = 10;
    // Literal enum values (RockSortField::DUE_DATE / SortDirection::DESC) —
    // enum ->value is not allowed in constant expressions until PHP 8.2.
    public const QUERY_DEFAULTS = [
        'sortField' => 'dueDate',
        'sortDirection' => 'DESC',
    ];
}
