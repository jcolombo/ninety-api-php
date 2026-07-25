<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity\Collection;

use Jcolombo\NinetyApiPhp\Entity\AbstractCollection;
use Jcolombo\NinetyApiPhp\Entity\Resource\Issue;

/**
 * Issues query collection — POST /issues/query (GetIssuesQueryDTO).
 *
 * Response envelope: PaginatedIssuesResponseDTO {items[], totalCount, params}.
 *
 * Query DTO filters (use {@see where()}): `teamId` (single Id or
 * comma-separated list — omit to query all Teams), `intervalCode`
 * (SHORT_TERM|LONG_TERM — note the query filter uses the RESPONSE field name,
 * not create's `interval`). Free text: `searchText` via {@see search()}.
 * Sorting: sortField/sortDirection (API defaults: createdDate DESC).
 */
class IssueCollection extends AbstractCollection
{
    public const RESOURCE_CLASS = Issue::class;
    public const QUERY_VIA = 'query';
    public const QUERY_SHAPE = 'paginated';
    public const PAGINATION_STYLE = 'pageIndex';
    public const SORT_STYLE = 'sortField';
}
