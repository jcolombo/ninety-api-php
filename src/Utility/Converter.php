<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Utility;

use Jcolombo\NinetyApiPhp\Configuration;

/**
 * PROP_TYPES value conversion.
 *
 * Two Ninety-specific behaviors: Ninety IDs are Mongo ObjectId strings, so
 * `resource:` / `collection:` references map to string IDs (not integers) and
 * an `objectId` primitive is supported; and
 * `enum:` types may reference a PHP 8.1 backed enum FQCN (e.g.
 * `enum:Jcolombo\NinetyApiPhp\Enum\RockStatusCode`) — values hydrate into
 * enum instances — in addition to the legacy pipe-list form (`enum:A|B|C`).
 */
class Converter
{
    /**
     * Map a PROP_TYPES type string to a PHP type name.
     */
    public static function getPrimitiveType(string $propType): string
    {
        $enumClass = self::enumClass($propType);
        if ($enumClass !== null) {
            return $enumClass;
        }
        return match (true) {
            $propType === 'text', $propType === 'html', $propType === 'date',
            $propType === 'numeric_string', $propType === 'objectId' => 'string',
            $propType === 'integer' => 'int',
            $propType === 'decimal' => 'float',
            $propType === 'boolean' => 'bool',
            $propType === 'datetime' => 'DateTimeImmutable',
            str_starts_with($propType, 'resource:') => 'string',
            str_starts_with($propType, 'collection:') => 'array',
            str_starts_with($propType, 'enum:') => 'string',
            str_starts_with($propType, 'intEnum:') => 'int',
            default => 'mixed',
        };
    }

    /**
     * Extract a backed-enum FQCN from an `enum:FQCN` prop type, or null when
     * the type is not an enum-class reference.
     *
     * @return ?class-string<\BackedEnum>
     */
    public static function enumClass(string $propType): ?string
    {
        if (!str_starts_with($propType, 'enum:')) {
            return null;
        }
        $ref = substr($propType, 5);
        if (!str_contains($ref, '\\') || !enum_exists($ref)) {
            return null;
        }
        return $ref;
    }

    public static function convertToPhpValue(mixed $value, string $propType): mixed
    {
        if ($value === null) {
            return null;
        }
        $enumClass = self::enumClass($propType);
        if ($enumClass !== null) {
            return self::toEnumInstance($value, $enumClass);
        }
        return match (true) {
            $propType === 'text', $propType === 'html' => (string) $value,
            $propType === 'integer' => (int) $value,
            $propType === 'decimal' => (float) $value,
            $propType === 'boolean' => self::toBool($value),
            $propType === 'date' => $value instanceof \DateTimeInterface
                ? $value->format('Y-m-d')
                : (string) $value,
            $propType === 'datetime' => self::toDateTime($value),
            $propType === 'numeric_string', $propType === 'objectId' => (string) $value,
            str_starts_with($propType, 'resource:') => (string) $value,
            str_starts_with($propType, 'collection:') => array_map('strval', (array) $value),
            str_starts_with($propType, 'enum:') => self::validateEnum((string) $value, $propType),
            str_starts_with($propType, 'intEnum:') => self::validateIntEnum((int) $value, $propType),
            default => $value,
        };
    }

    public static function convertForRequest(mixed $value, string $propType): mixed
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }
        if ($value instanceof \DateTimeInterface) {
            return self::formatForWire($value);
        }
        if (is_array($value)) {
            // Normalize enum/date elements inside array payloads deterministically
            return array_map(
                static fn (mixed $v): mixed => self::convertForRequest($v, 'mixed'),
                $value
            );
        }
        if ($propType === 'boolean') {
            return (bool) $value;
        }
        return $value;
    }

    /**
     * Stringify a value for URL query-string filters. NOTE: intentionally NOT
     * used by AbstractCollection::where() — Ninety's POST query DTOs take
     * native JSON types (bool/int/string), which flow through
     * {@see convertForRequest()} instead. Kept for GET query-param helpers.
     */
    public static function convertForFilter(mixed $value, string $propType): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }
        if ($value instanceof \DateTimeInterface) {
            return self::formatForWire($value);
        }
        return (string) $value;
    }

    /**
     * Format a date/time for the Ninety wire: millisecond-precision UTC
     * ISO 8601 (`2026-06-30T23:59:59.000Z`) — the shape used throughout the
     * swagger examples and by KPI period keys.
     */
    public static function formatForWire(\DateTimeInterface $value): string
    {
        return \DateTimeImmutable::createFromInterface($value)
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s.v\Z');
    }

    /**
     * Total datetime hydration: accepts DateTimeInterface instances and date
     * strings. Malformed strings never throw — they dispatch a WARN and yield
     * null (mirrors decodeBody / enum-fallback behavior).
     */
    private static function toDateTime(mixed $value): ?\DateTimeImmutable
    {
        if ($value instanceof \DateTimeImmutable) {
            return $value;
        }
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value);
        }
        if (!is_string($value) && !is_numeric($value)) {
            Error::handle(ErrorSeverity::WARN, 'Cannot convert ' . gettype($value) . ' to datetime');
            return null;
        }
        if (trim((string) $value) === '') {
            // PHP would silently parse '' as "now" — treat empty as absent.
            return null;
        }
        try {
            return new \DateTimeImmutable((string) $value);
        } catch (\Exception $e) {
            Error::handle(ErrorSeverity::WARN, "Invalid datetime string '{$value}': " . $e->getMessage());
            return null;
        }
    }

    /**
     * Strict boolean hydration. Real booleans/ints cast as expected; hostile
     * string forms ("false", "0", "off", "no") map to false instead of the
     * PHP-native truthy trap where `(bool) "false" === true`.
     */
    private static function toBool(mixed $value): bool
    {
        if (is_string($value)) {
            return !in_array(strtolower(trim($value)), ['false', '0', '', 'off', 'no', 'null'], true);
        }
        return (bool) $value;
    }

    /**
     * Hydrate a raw value into a backed-enum instance. Existing instances of
     * the target enum pass through; unknown raw values fall back to the raw
     * value (the live API is the final validator) with a devMode WARN.
     *
     * Never throws: `tryFrom()` is only attempted when the raw value's type
     * matches the enum's backing type (all SDK enums are string-backed —
     * under strict_types, `StringEnum::tryFrom(5)` would raise a TypeError).
     *
     * @param class-string<\BackedEnum> $enumClass
     */
    private static function toEnumInstance(mixed $value, string $enumClass): mixed
    {
        if ($value instanceof $enumClass) {
            return $value;
        }
        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }
        if (is_string($value) || is_int($value)) {
            try {
                $instance = $enumClass::tryFrom($value);
            } catch (\TypeError) {
                // Backing-type mismatch (e.g. int for a string-backed enum)
                $instance = null;
            }
            if ($instance !== null) {
                return $instance;
            }
        }
        if (Configuration::get('devMode')) {
            $printable = is_scalar($value) ? (string) $value : gettype($value);
            Error::handle(ErrorSeverity::WARN, "Value '{$printable}' is not a valid {$enumClass} case");
        }
        return $value;
    }

    private static function validateEnum(string $value, string $propType): string
    {
        if (Configuration::get('devMode')) {
            $options = explode('|', substr($propType, 5));
            if (!in_array($value, $options, true)) {
                Error::handle(ErrorSeverity::WARN, "Value '{$value}' not in enum options: {$propType}");
            }
        }
        return $value;
    }

    private static function validateIntEnum(int $value, string $propType): int
    {
        if (Configuration::get('devMode')) {
            $options = array_map('intval', explode('|', substr($propType, 8)));
            if (!in_array($value, $options, true)) {
                Error::handle(ErrorSeverity::WARN, "Value '{$value}' not in intEnum options: {$propType}");
            }
        }
        return $value;
    }
}
