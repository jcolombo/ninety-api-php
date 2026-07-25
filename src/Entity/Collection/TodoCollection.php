<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity\Collection;

use Jcolombo\NinetyApiPhp\Entity\AbstractCollection;
use Jcolombo\NinetyApiPhp\Entity\Resource\Todo;

/**
 * To-Dos query collection — POST /todos/query (GetTodosQueryDTO).
 *
 * Response: a BARE JSON array of TodoResponseDTO — no pagination envelope,
 * so fetchAll() pages until a short/empty page comes back.
 *
 * To-Dos pagination/sorting differ from every other Ninety domain:
 * 1-based `page` (not `pageIndex`) and lowercase `sort`/`order`
 * (not sortField/sortDirection) — limit() and sort() map automatically.
 * pageSize max is 100 per swagger.
 *
 * Query DTO filters (use {@see where()}): `teamId`, `isPersonal`,
 * `completed`, `archived`, `title` (exact match). Free text: `searchText`
 * via {@see search()}.
 */
class TodoCollection extends AbstractCollection
{
    public const RESOURCE_CLASS = Todo::class;
    public const QUERY_VIA = 'query';
    public const QUERY_SHAPE = 'bare';
    public const PAGINATION_STYLE = 'page';
    public const SORT_STYLE = 'sort';
}
