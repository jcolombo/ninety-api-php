<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Entity\Collection\KpiCollection;
use Jcolombo\NinetyApiPhp\Entity\Resource\Kpi;
use Jcolombo\NinetyApiPhp\Entity\Resource\Note;
use Jcolombo\NinetyApiPhp\Entity\Resource\Score;
use Jcolombo\NinetyApiPhp\Enum\KpiCurrency;
use Jcolombo\NinetyApiPhp\Enum\KpiSortField;
use Jcolombo\NinetyApiPhp\Enum\KpiType;
use Jcolombo\NinetyApiPhp\Enum\KpiUnit;
use Jcolombo\NinetyApiPhp\Enum\PeriodInterval;

/**
 * Exact-spec coverage for the 5 Scorecard operations:
 *   POST   /scorecard/kpis/query                            (PaginatedKpiResponseDTO)
 *   POST   /scorecard/kpis/{kpiId}/scores                   (upsert, 200)
 *   DELETE /scorecard/kpis/{kpiId}/scores/{periodStartDate} (204)
 *   POST   /scorecard/kpis/{kpiId}/notes                    (upsert, 200)
 *   DELETE /scorecard/kpis/{kpiId}/notes/{periodStartDate}  (204)
 */
class ScorecardResourceTest extends TestCase
{
    private const KPI_ID = '64d6a32564d6a32564d6a325';

    private function kpiBody(array $overrides = []): array
    {
        return array_merge([
            '_id' => self::KPI_ID,
            'currency' => 'USD',
            'defaultGoal' => ['value' => 100, 'orientation' => 'gte'],
            'periodInterval' => 'weekly',
            'title' => 'Weekly Revenue',
            'unit' => 'dollar',
            'userId' => '507f1f77bcf86cd799439013',
            'userFullName' => 'Jane Smith',
            'type' => 'active',
            'attachmentCount' => 0,
            'isSmart' => false,
            'isUsedInFormula' => false,
            'lastScoreUpdatedAt' => '2024-03-15T10:30:00.000Z',
            'teams' => [['id' => '507f1f77bcf86cd799439011', 'name' => 'Leadership']],
            'scorecards' => [['id' => 'sc0000000000000000000001', 'name' => 'Leadership Scorecard']],
        ], $overrides);
    }

    // ── POST /scorecard/kpis/query ──────────────────────────────────────

    public function testQueryPostsDtoAndUnwrapsPaginatedKpiEnvelope(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode([
                'currentPage' => 1,
                'items' => [
                    $this->kpiBody(),
                    $this->kpiBody(['_id' => '64d6a32564d6a32564d6a326', 'title' => 'NPS', 'unit' => 'number', 'type' => 'archived']),
                ],
                'itemsCount' => 2,
                'totalCount' => 7,
                'totalPages' => 4,
            ])),
        ], $history);

        $kpis = $ninety->kpis();
        $this->assertInstanceOf(KpiCollection::class, $kpis);

        $kpis->where('periodInterval', PeriodInterval::WEEKLY)
            ->where('userIds', ['507f1f77bcf86cd799439013', '507f1f77bcf86cd799439016'])
            ->search('Revenue')
            ->sort(KpiSortField::TITLE, 'asc')
            ->fetch();

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/scorecard/kpis/query', $request->getUri()->getPath());
        $this->assertSame([
            'periodInterval' => 'weekly', // enum serialized
            'userIds' => ['507f1f77bcf86cd799439013', '507f1f77bcf86cd799439016'],
            'searchText' => 'Revenue',
            'sortField' => 'title',
            'sortDirection' => 'ASC',
            'pageIndex' => 0,
            'pageSize' => 25,
        ], json_decode((string) $request->getBody(), true));

        $this->assertCount(2, $kpis);
        $this->assertSame(7, $kpis->totalCount()); // server total across all pages

        $revenue = $kpis[self::KPI_ID];
        $this->assertInstanceOf(Kpi::class, $revenue);
        $this->assertSame(KpiUnit::DOLLAR, $revenue->get('unit'));
        $this->assertSame(KpiCurrency::USD, $revenue->get('currency'));
        $this->assertSame(PeriodInterval::WEEKLY, $revenue->get('periodInterval'));
        $this->assertSame(KpiType::ACTIVE, $revenue->get('type'));
        $this->assertSame(KpiType::ARCHIVED, $kpis['64d6a32564d6a32564d6a326']->get('type'));
    }

    // ── POST /scorecard/kpis/{kpiId}/scores (upsert, 200) ──────────────

    public function testPutScoreUpsertsAndReturnsScoreEntity(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode([
                'id' => 'aaa000000000000000000050',
                'value' => 95,
                'periodStartDate' => '2024-01-01T00:00:00.000Z',
            ])),
        ], $history);

        $kpi = (new Kpi($ninety))->forId(self::KPI_ID);
        $score = $kpi->putScore(95, '2024-01-01T00:00:00.000Z');

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/scorecard/kpis/' . self::KPI_ID . '/scores', $request->getUri()->getPath());
        $this->assertSame([
            'value' => 95,
            'periodStartDate' => '2024-01-01T00:00:00.000Z', // string passes through untouched
        ], json_decode((string) $request->getBody(), true));

        $this->assertInstanceOf(Score::class, $score);
        $this->assertSame('aaa000000000000000000050', $score->id());
        $this->assertSame(95.0, $score->get('value'));
        $this->assertInstanceOf(\DateTimeImmutable::class, $score->get('periodStartDate'));
    }

    // ── DELETE /scorecard/kpis/{kpiId}/scores/{periodStartDate} (204) ──

    public function testDeleteScoreFormatsDateTimeAndReturns204True(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(204, [], '')], $history);

        $kpi = (new Kpi($ninety))->forId(self::KPI_ID);
        $result = $kpi->deleteScore(new \DateTimeImmutable('2024-01-01T00:00:00.000Z'));

        $this->assertTrue($result);
        $request = $history[0]['request'];
        $this->assertSame('DELETE', $request->getMethod());
        // DateTimeInterface → millisecond UTC ISO 8601, URL-encoded path segment
        $this->assertSame(
            '/v1/scorecard/kpis/' . self::KPI_ID . '/scores/2024-01-01T00%3A00%3A00.000Z',
            $request->getUri()->getPath()
        );
        $this->assertSame('', (string) $request->getBody());
    }

    // ── POST /scorecard/kpis/{kpiId}/notes (upsert, 200) ───────────────

    public function testPutNoteUpsertsAndReturnsNoteEntity(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode([
                'id' => 'bbb000000000000000000060',
                'note' => 'Great progress this week!',
                'periodStartDate' => '2024-01-01T00:00:00.000Z',
            ])),
        ], $history);

        $kpi = (new Kpi($ninety))->forId(self::KPI_ID);
        $note = $kpi->putNote('Great progress this week!', '2024-01-01T00:00:00.000Z');

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/scorecard/kpis/' . self::KPI_ID . '/notes', $request->getUri()->getPath());
        $this->assertSame([
            'note' => 'Great progress this week!',
            'periodStartDate' => '2024-01-01T00:00:00.000Z',
        ], json_decode((string) $request->getBody(), true));

        $this->assertInstanceOf(Note::class, $note);
        $this->assertSame('bbb000000000000000000060', $note->id());
        $this->assertSame('Great progress this week!', $note->get('note'));
    }

    // ── DELETE /scorecard/kpis/{kpiId}/notes/{periodStartDate} (204) ───

    public function testDeleteNoteReturns204True(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(204, [], '')], $history);

        $kpi = (new Kpi($ninety))->forId(self::KPI_ID);
        $result = $kpi->deleteNote('2024-01-01T00:00:00.000Z');

        $this->assertTrue($result);
        $request = $history[0]['request'];
        $this->assertSame('DELETE', $request->getMethod());
        $this->assertSame(
            '/v1/scorecard/kpis/' . self::KPI_ID . '/notes/2024-01-01T00%3A00%3A00.000Z',
            $request->getUri()->getPath()
        );
    }

    // ── Guard rails ─────────────────────────────────────────────────────

    public function testKpiDirectCrudVerbsAreGuardedWithoutNetwork(): void
    {
        Configuration::set('error.handlers.fatal', ['echo']);
        $this->expectOutputRegex(
            '/(?s)KPI does not support fetch\(\).*'
            . 'KPI does not support create\(\).*'
            . 'KPI does not support update\(\).*'
            . 'KPI does not support delete\(\)/'
        );

        $history = [];
        $ninety = $this->makeMockedConnection([], $history);

        $kpi = new Kpi($ninety);
        $kpi->fetch(self::KPI_ID);
        $kpi->create();
        $kpi->update();
        $this->assertFalse($kpi->delete());

        $this->assertCount(0, $history);
    }

    public function testSubResourceCallsWithoutKpiIdWarnAndSkipNetwork(): void
    {
        Configuration::set('error.handlers.warn', ['echo']);
        $this->expectOutputRegex('/(?s)KPI putScore: no KPI Id set.*KPI deleteNote: no KPI Id set/');

        $history = [];
        $ninety = $this->makeMockedConnection([], $history);

        $kpi = new Kpi($ninety);
        $this->assertNull($kpi->putScore(100, '2024-01-01T00:00:00.000Z'));
        $this->assertFalse($kpi->deleteNote('2024-01-01T00:00:00.000Z'));

        $this->assertCount(0, $history);
    }
}
