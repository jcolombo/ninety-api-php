<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use Jcolombo\NinetyApiPhp\Utility\Converter;
use Jcolombo\NinetyApiPhp\Utility\HttpMethod;

class ConverterTest extends TestCase
{
    public function testGetPrimitiveType(): void
    {
        $this->assertSame('string', Converter::getPrimitiveType('text'));
        $this->assertSame('string', Converter::getPrimitiveType('html'));
        $this->assertSame('string', Converter::getPrimitiveType('date'));
        $this->assertSame('string', Converter::getPrimitiveType('numeric_string'));
        $this->assertSame('string', Converter::getPrimitiveType('objectId'));
        $this->assertSame('int', Converter::getPrimitiveType('integer'));
        $this->assertSame('float', Converter::getPrimitiveType('decimal'));
        $this->assertSame('bool', Converter::getPrimitiveType('boolean'));
        $this->assertSame('DateTimeImmutable', Converter::getPrimitiveType('datetime'));
        $this->assertSame('string', Converter::getPrimitiveType('enum:ON_TRACK|OFF_TRACK'));
        $this->assertSame('int', Converter::getPrimitiveType('intEnum:1|2|3'));
        $this->assertSame('mixed', Converter::getPrimitiveType('unknown_type'));
    }

    public function testResourceReferencesAreStringIds(): void
    {
        // Ninety IDs are Mongo ObjectId strings — never ints.
        $this->assertSame('string', Converter::getPrimitiveType('resource:team'));
        $this->assertSame('array', Converter::getPrimitiveType('collection:milestone'));

        $this->assertSame('64f1a2b3c4d5e6f708192a3b', Converter::convertToPhpValue('64f1a2b3c4d5e6f708192a3b', 'resource:team'));
        $this->assertSame(
            ['64f1a2b3c4d5e6f708192a3b', '74f1a2b3c4d5e6f708192a3c'],
            Converter::convertToPhpValue(['64f1a2b3c4d5e6f708192a3b', '74f1a2b3c4d5e6f708192a3c'], 'collection:milestone')
        );
    }

    public function testConvertToPhpValue(): void
    {
        $this->assertNull(Converter::convertToPhpValue(null, 'text'));
        $this->assertSame('hello', Converter::convertToPhpValue('hello', 'text'));
        $this->assertSame(42, Converter::convertToPhpValue('42', 'integer'));
        $this->assertSame(4.5, Converter::convertToPhpValue('4.5', 'decimal'));
        $this->assertTrue(Converter::convertToPhpValue(1, 'boolean'));
        $this->assertSame('2026-01-15', Converter::convertToPhpValue('2026-01-15', 'date'));
        $this->assertSame('64f1a2b3', Converter::convertToPhpValue('64f1a2b3', 'objectId'));

        $datetime = Converter::convertToPhpValue('2026-01-15T10:30:00Z', 'datetime');
        $this->assertInstanceOf(\DateTimeImmutable::class, $datetime);
        $this->assertSame('2026-01-15T10:30:00+00:00', $datetime->format('c'));
    }

    public function testEnumValuePassthrough(): void
    {
        $this->assertSame('ON_TRACK', Converter::convertToPhpValue('ON_TRACK', 'enum:ON_TRACK|OFF_TRACK'));
        $this->assertSame(2, Converter::convertToPhpValue('2', 'intEnum:1|2|3'));
    }

    public function testConvertForRequest(): void
    {
        $this->assertNull(Converter::convertForRequest(null, 'text'));
        $this->assertSame('plain', Converter::convertForRequest('plain', 'text'));
        $this->assertTrue(Converter::convertForRequest(1, 'boolean'));

        // Dates go out in Ninety's documented millisecond-UTC wire shape.
        $dt = new \DateTimeImmutable('2026-01-15T10:30:00+00:00');
        $this->assertSame('2026-01-15T10:30:00.000Z', Converter::convertForRequest($dt, 'datetime'));

        // Any DateTimeInterface works, and non-UTC offsets normalize to UTC.
        $mutable = new \DateTime('2026-01-15T05:30:00-05:00');
        $this->assertSame('2026-01-15T10:30:00.000Z', Converter::convertForRequest($mutable, 'datetime'));

        // Backed enums serialize to their value automatically.
        $this->assertSame('PATCH', Converter::convertForRequest(HttpMethod::PATCH, 'text'));

        // Arrays normalize enum / DateTime elements recursively.
        $this->assertSame(
            ['PATCH', '2026-01-15T10:30:00.000Z', 'plain'],
            Converter::convertForRequest([HttpMethod::PATCH, $dt, 'plain'], 'mixed')
        );
    }

    public function testDatetimeHydrationIsTotal(): void
    {
        // Malformed values never throw — WARN + null.
        $this->assertNull(Converter::convertToPhpValue('not-a-date', 'datetime'));
        $this->assertNull(Converter::convertToPhpValue(['nested'], 'datetime'));

        // DateTimeInterface instances pass through / convert.
        $immutable = new \DateTimeImmutable('2026-01-15T10:30:00Z');
        $this->assertSame($immutable, Converter::convertToPhpValue($immutable, 'datetime'));

        $mutable = new \DateTime('2026-01-15T10:30:00Z');
        $converted = Converter::convertToPhpValue($mutable, 'datetime');
        $this->assertInstanceOf(\DateTimeImmutable::class, $converted);
        $this->assertSame('2026-01-15T10:30:00+00:00', $converted->format('c'));
    }

    public function testDateAcceptsDateTimeObjects(): void
    {
        $this->assertSame(
            '2026-01-15',
            Converter::convertToPhpValue(new \DateTimeImmutable('2026-01-15T10:30:00Z'), 'date')
        );
        $this->assertSame(
            '2026-01-15',
            Converter::convertToPhpValue(new \DateTime('2026-01-15'), 'date')
        );
    }

    public function testConvertForFilter(): void
    {
        $this->assertSame('true', Converter::convertForFilter(true, 'boolean'));
        $this->assertSame('false', Converter::convertForFilter(false, 'boolean'));
        $this->assertSame('42', Converter::convertForFilter(42, 'integer'));
        $this->assertSame('GET', Converter::convertForFilter(HttpMethod::GET, 'text'));

        $dt = new \DateTimeImmutable('2026-01-15T10:30:00+00:00');
        $this->assertSame('2026-01-15T10:30:00.000Z', Converter::convertForFilter($dt, 'datetime'));
    }
}
