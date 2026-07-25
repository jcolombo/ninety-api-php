<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Enum;

/**
 * Sort direction for query endpoints (Issues, KPIs, Rocks: `sortDirection`).
 *
 * To-Dos are the odd one out — their query DTO takes a lowercase `order`
 * (`asc`|`desc`); use {@see lower()} / {@see resolveLower()} for that mapping.
 */
enum SortDirection: string
{
    use ResolvesValue;

    case ASC = 'ASC';
    case DESC = 'DESC';

    /** Lowercase form used by the To-Dos query `order` field. */
    public function lower(): string
    {
        return strtolower($this->value);
    }

    /**
     * Normalize an enum instance or string (any case) into the lowercase
     * `asc`|`desc` form used by the To-Dos query DTO.
     */
    public static function resolveLower(self|string|null $value): ?string
    {
        $resolved = self::resolve(is_string($value) ? strtoupper($value) : $value);
        return $resolved === null ? null : strtolower($resolved);
    }
}
