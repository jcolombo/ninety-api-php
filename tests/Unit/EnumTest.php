<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Enum\IntervalCode;
use Jcolombo\NinetyApiPhp\Enum\KpiCurrency;
use Jcolombo\NinetyApiPhp\Enum\KpiSortField;
use Jcolombo\NinetyApiPhp\Enum\KpiType;
use Jcolombo\NinetyApiPhp\Enum\KpiUnit;
use Jcolombo\NinetyApiPhp\Enum\PeriodInterval;
use Jcolombo\NinetyApiPhp\Enum\RockFutureScope;
use Jcolombo\NinetyApiPhp\Enum\RockLevelCode;
use Jcolombo\NinetyApiPhp\Enum\RockQuarter;
use Jcolombo\NinetyApiPhp\Enum\RockSortField;
use Jcolombo\NinetyApiPhp\Enum\RockStatusCode;
use Jcolombo\NinetyApiPhp\Enum\SortDirection;

class EnumTest extends TestCase
{
    /**
     * Exact case values per the Ninety swagger spec (2026-07-24 snapshot).
     */
    public static function enumValueProvider(): array
    {
        return [
            'IntervalCode' => [IntervalCode::class, ['SHORT_TERM', 'LONG_TERM']],
            'SortDirection' => [SortDirection::class, ['ASC', 'DESC']],
            'RockSortField' => [RockSortField::class, [
                'title', 'statusCode', 'dueDate', 'completedDate', 'owner', 'team', 'dueDateQuarter',
            ]],
            'RockStatusCode' => [RockStatusCode::class, ['OFF_TRACK', 'ON_TRACK', 'DONE', 'CANCELED']],
            'RockLevelCode' => [RockLevelCode::class, [
                'USER', 'COMPANY_AND_DEPARTMENT', 'COMPANY', 'DEPARTMENT',
            ]],
            'RockQuarter' => [RockQuarter::class, ['Q1', 'Q2', 'Q3', 'Q4', 'None']],
            'RockFutureScope' => [RockFutureScope::class, ['Current', 'Next', 'Later', 'Future']],
            'PeriodInterval' => [PeriodInterval::class, ['weekly', 'monthly', 'quarterly', 'annual']],
            'KpiSortField' => [KpiSortField::class, ['id', 'owner', 'title']],
            'KpiUnit' => [KpiUnit::class, [
                'number', 'percentage', 'yesno', 'time', 'dollar', 'euro', 'pound',
            ]],
            'KpiCurrency' => [KpiCurrency::class, ['USD', 'AUD', 'CAD', 'EUR', 'GBP']],
            'KpiType' => [KpiType::class, ['active', 'archived']],
        ];
    }

    /**
     * @dataProvider enumValueProvider
     */
    public function testEnumMatchesSpecExactly(string $enumClass, array $expectedValues): void
    {
        $this->assertSame($expectedValues, $enumClass::values());
        foreach ($expectedValues as $value) {
            $this->assertSame($value, $enumClass::from($value)->value);
        }
    }

    public function testResolveAcceptsEnumInstance(): void
    {
        $this->assertSame('ON_TRACK', RockStatusCode::resolve(RockStatusCode::ON_TRACK));
    }

    public function testResolveAcceptsRawString(): void
    {
        $this->assertSame('DONE', RockStatusCode::resolve('DONE'));
    }

    public function testResolveNullPassesThrough(): void
    {
        $this->assertNull(RockStatusCode::resolve(null));
    }

    public function testResolveUnknownStringPassesThroughSilentlyOutsideDevMode(): void
    {
        $this->expectOutputString('');
        Configuration::set('error.handlers.warn', ['echo']);
        $this->assertSame('BOGUS', RockStatusCode::resolve('BOGUS'));
    }

    public function testResolveUnknownStringWarnsInDevMode(): void
    {
        Configuration::set('devMode', true);
        Configuration::set('error.handlers.warn', ['echo']);
        $this->expectOutputRegex('/\[WARN\].*BOGUS.*RockStatusCode/');
        $this->assertSame('BOGUS', RockStatusCode::resolve('BOGUS'));
    }

    public function testSortDirectionLower(): void
    {
        $this->assertSame('asc', SortDirection::ASC->lower());
        $this->assertSame('desc', SortDirection::DESC->lower());
    }

    public function testSortDirectionResolveLower(): void
    {
        $this->assertSame('asc', SortDirection::resolveLower(SortDirection::ASC));
        $this->assertSame('desc', SortDirection::resolveLower('DESC'));
        $this->assertSame('desc', SortDirection::resolveLower('desc'));
        $this->assertNull(SortDirection::resolveLower(null));
    }

    public function testRockFutureScopeAllPseudoValue(): void
    {
        $this->assertSame('all', RockFutureScope::ALL_SCOPES);
        $this->assertNull(RockFutureScope::tryFrom('all'));
    }
}
