<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Enum;

/**
 * Rock future-scope bucket.
 *
 * The /rocks/query filter additionally accepts the literal string `all`
 * (returns Rocks across every scope) — pass {@see RockFutureScope::ALL_SCOPES}
 * or the raw string `'all'` for that; entity fields only ever hold the four
 * scoped values.
 */
enum RockFutureScope: string
{
    use ResolvesValue;

    case CURRENT = 'Current';
    case NEXT = 'Next';
    case LATER = 'Later';
    case FUTURE = 'Future';

    /** Query-only pseudo-value accepted by POST /rocks/query. */
    public const ALL_SCOPES = 'all';
}
