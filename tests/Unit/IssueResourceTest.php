<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use Jcolombo\NinetyApiPhp\Entity\Collection\IssueCollection;
use Jcolombo\NinetyApiPhp\Entity\Resource\Issue;
use Jcolombo\NinetyApiPhp\Enum\IntervalCode;

/**
 * Exact-spec coverage for the 5 Issues operations:
 *   POST /issues/query, POST /issues, GET/PATCH/DELETE /issues/{issueId}
 */
class IssueResourceTest extends TestCase
{
    private function issueBody(array $overrides = []): array
    {
        return array_merge([
            'id' => '507f1f77bcf86cd799439011',
            'userId' => '507f1f77bcf86cd799439012',
            'teamId' => '507f1f77bcf86cd799439013',
            'companyId' => '507f1f77bcf86cd799439014',
            'archived' => false,
            'completed' => false,
            'createdBy' => 'Jane Smith',
            'deleted' => false,
            'description' => '<p>Revenue projections are inconsistent with actuals.</p>',
            'intervalCode' => 'SHORT_TERM',
            'priority' => 3,
            'title' => 'Cash flow projections are off',
            'createdDate' => '2024-01-15T09:00:00.000Z',
        ], $overrides);
    }

    // ── POST /issues/query ──────────────────────────────────────────────

    public function testQueryPostsDtoAndUnwrapsPaginatedEnvelope(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode([
                'items' => [
                    $this->issueBody(),
                    $this->issueBody(['id' => '507f1f77bcf86cd799439022', 'title' => 'Second', 'intervalCode' => 'LONG_TERM']),
                ],
                'totalCount' => 12,
                'params' => ['pageIndex' => 0, 'pageSize' => 25],
            ])),
        ], $history);

        $issues = $ninety->issues();
        $this->assertInstanceOf(IssueCollection::class, $issues);

        $issues->where('teamId', '507f1f77bcf86cd799439013')
            ->where('intervalCode', IntervalCode::SHORT_TERM)
            ->search('cash flow')
            ->sort('createdDate', 'desc')
            ->fetch();

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/issues/query', $request->getUri()->getPath());
        $this->assertSame([
            'teamId' => '507f1f77bcf86cd799439013',
            'intervalCode' => 'SHORT_TERM', // enum serialized; query uses the RESPONSE field name
            'searchText' => 'cash flow',
            'sortField' => 'createdDate',
            'sortDirection' => 'DESC',
            'pageIndex' => 0,
            'pageSize' => 25,
        ], json_decode((string) $request->getBody(), true));

        $this->assertCount(2, $issues);
        $this->assertSame(12, $issues->totalCount()); // server total, not page size
        $first = $issues['507f1f77bcf86cd799439011'];
        $this->assertInstanceOf(Issue::class, $first);
        $this->assertSame(IntervalCode::SHORT_TERM, $first->get('intervalCode'));
        $this->assertSame(
            IntervalCode::LONG_TERM,
            $issues['507f1f77bcf86cd799439022']->get('intervalCode')
        );
    }

    // ── POST /issues (201) ──────────────────────────────────────────────

    public function testCreateSendsIntervalNotIntervalCode(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(201, [], json_encode($this->issueBody())),
        ], $history);

        $issue = new Issue($ninety);
        $issue->set('title', 'Cash flow projections are off')
            ->set('teamId', '507f1f77bcf86cd799439013')
            ->set('interval', IntervalCode::SHORT_TERM) // caller-facing alias
            ->set('description', '<p>Revenue projections are inconsistent with actuals.</p>')
            ->set('priority', 3);

        // Alias reads back through the canonical prop
        $this->assertSame(IntervalCode::SHORT_TERM, $issue->get('interval'));
        $this->assertSame(IntervalCode::SHORT_TERM, $issue->get('intervalCode'));

        $issue->create();

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/issues', $request->getUri()->getPath());
        $this->assertSame([
            'title' => 'Cash flow projections are off',
            'teamId' => '507f1f77bcf86cd799439013',
            'description' => '<p>Revenue projections are inconsistent with actuals.</p>',
            'priority' => 3,
            'interval' => 'SHORT_TERM', // wire field renamed from intervalCode
        ], json_decode((string) $request->getBody(), true));

        // 201 response hydrated back
        $this->assertSame('507f1f77bcf86cd799439011', $issue->id());
        $this->assertFalse($issue->isDirty());
    }

    // ── GET /issues/{issueId} ───────────────────────────────────────────

    public function testFetchHydratesResponseDto(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode($this->issueBody())),
        ], $history);

        $issue = (new Issue($ninety))->fetch('507f1f77bcf86cd799439011');

        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/v1/issues/507f1f77bcf86cd799439011', $request->getUri()->getPath());

        $this->assertSame('507f1f77bcf86cd799439011', $issue->id());
        $this->assertSame('Cash flow projections are off', $issue->get('title'));
        $this->assertSame(IntervalCode::SHORT_TERM, $issue->get('intervalCode'));
        $this->assertSame(3, $issue->get('priority'));
        $this->assertFalse($issue->get('completed'));
        $this->assertSame('Jane Smith', $issue->get('createdBy'));
        $this->assertInstanceOf(\DateTimeImmutable::class, $issue->get('createdDate'));
        $this->assertFalse($issue->isDirty());
    }

    // ── PATCH /issues/{issueId} ─────────────────────────────────────────

    public function testUpdatePatchesDirtyFieldsWithIntervalAlias(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode(
                $this->issueBody(['title' => 'Renamed issue', 'intervalCode' => 'LONG_TERM'])
            )),
        ], $history);

        $issue = new Issue($ninety);
        $issue->hydrate($this->issueBody());

        $issue->set('title', 'Renamed issue')
            ->set('interval', 'LONG_TERM')       // alias + raw string accepted
            ->set('createdBy', 'Hacker');        // READONLY — never sent
        $issue->update();

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('PATCH', $request->getMethod());
        $this->assertSame('/v1/issues/507f1f77bcf86cd799439011', $request->getUri()->getPath());
        $this->assertSame([
            'title' => 'Renamed issue',
            'interval' => 'LONG_TERM', // dirty intervalCode renamed for the wire
        ], json_decode((string) $request->getBody(), true));

        $this->assertSame(IntervalCode::LONG_TERM, $issue->get('intervalCode'));
        $this->assertFalse($issue->isDirty());
    }

    // ── DELETE /issues/{issueId} (204) ──────────────────────────────────

    public function testDelete204ReturnsTrueAndKeepsState(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(204, [], '')], $history);

        $issue = new Issue($ninety);
        $issue->hydrate($this->issueBody());

        $this->assertTrue($issue->delete());

        $request = $history[0]['request'];
        $this->assertSame('DELETE', $request->getMethod());
        $this->assertSame('/v1/issues/507f1f77bcf86cd799439011', $request->getUri()->getPath());
        $this->assertSame('', (string) $request->getBody());

        // Empty 204 body — local state stays readable
        $this->assertSame('Cash flow projections are off', $issue->get('title'));
    }

    // ── classMap wiring ─────────────────────────────────────────────────

    public function testListResolvesIssueCollectionThroughEntityMap(): void
    {
        $collection = Issue::list();
        $this->assertInstanceOf(IssueCollection::class, $collection);
        $this->assertSame('issues', $collection->apiPath());
    }
}
