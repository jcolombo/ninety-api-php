<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Enum;

use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Utility\Error;
use Jcolombo\NinetyApiPhp\Utility\ErrorSeverity;

/**
 * Shared behavior for the SDK's backed string enums.
 *
 * The public API accepts enum instances OR raw strings everywhere an enum is
 * expected. {@see resolve()} normalizes either into the raw API string. Unknown
 * strings pass through untouched (the live API is the final validator) — in
 * devMode a WARN is dispatched so typos surface during development.
 */
trait ResolvesValue
{
    /**
     * Normalize an enum instance or raw string into the API string value.
     */
    public static function resolve(self|string|null $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof self) {
            return $value->value;
        }
        if (Configuration::get('devMode') && self::tryFrom($value) === null) {
            Error::handle(
                ErrorSeverity::WARN,
                "'{$value}' is not a known " . static::class . ' value'
            );
        }
        return $value;
    }

    /**
     * All raw string values of this enum.
     *
     * @return string[]
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
