<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity\Collection;

use Jcolombo\NinetyApiPhp\Entity\AbstractCollection;
use Jcolombo\NinetyApiPhp\Entity\Resource\Kpi;

/**
 * Scorecard KPIs (Measurables) query collection —
 * POST /scorecard/kpis/query (GetKpisQueryDTO).
 *
 * Response envelope: PaginatedKpiResponseDTO
 * {currentPage, items[], itemsCount, totalCount, totalPages}.
 *
 * Query DTO filters (use {@see where()}): `periodInterval` (PeriodInterval),
 * `searchOwner` (owner name fragment), `searchTitle` (title-only text),
 * `unassignedOnly` (bool), `userIds` (string[] of owner Ids), `excludeKpiIds`
 * (string[] of Measurable Ids to omit). Free text over title + description:
 * `searchText` via {@see search()}. Sorting: sortField (KpiSortField:
 * id|owner|title) / sortDirection.
 */
class KpiCollection extends AbstractCollection
{
    public const RESOURCE_CLASS = Kpi::class;
    public const QUERY_VIA = 'query';
    public const QUERY_SHAPE = 'paginated';
    public const PAGINATION_STYLE = 'pageIndex';
    public const SORT_STYLE = 'sortField';
}
