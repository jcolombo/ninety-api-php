<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Entity\AbstractCollection;
use Jcolombo\NinetyApiPhp\Enum\IntervalCode;
use Jcolombo\NinetyApiPhp\Enum\RockSortField;
use Jcolombo\NinetyApiPhp\Enum\SortDirection;
use Jcolombo\NinetyApiPhp\Tests\Support\StubBareCollection;
use Jcolombo\NinetyApiPhp\Tests\Support\StubGetCollection;
use Jcolombo\NinetyApiPhp\Tests\Support\StubItem;
use Jcolombo\NinetyApiPhp\Tests\Support\StubPaginatedCollection;
use Jcolombo\NinetyApiPhp\Tests\Support\StubTeamMapCollection;
use Jcolombo\NinetyApiPhp\Tests\Support\StubWidget;

class AbstractCollectionTest extends TestCase
{
    private function item(string $id, string $name = 'Item'): array
    {
        return ['id' => $id, 'name' => $name, 'teamId' => 't1', 'completed' => false];
    }

    private function paginated(array $items, int $totalCount): string
    {
        return json_encode(['items' => $items, 'totalCount' => $totalCount]);
    }

    // ── Query body assembly ─────────────────────────────────────────────

    public function testPaginatedFetchBuildsExactQueryBody(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], $this->paginated([$this->item('a1'), $this->item('a2')], 10)),
        ], $history);

        $collection = new StubPaginatedCollection($ninety);
        $collection->where('teamId', 't1')
            ->where('intervalCode', IntervalCode::SHORT_TERM) // enum coerced
            ->search('supply chain')
            ->sort('createdDate', 'desc')                     // any-case direction
            ->limit(1, 2)
            ->fetch();

        $request = $history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/items/query', $request->getUri()->getPath());
        $this->assertSame([
            'teamId' => 't1',
            'intervalCode' => 'SHORT_TERM',
            'searchText' => 'supply chain',
            'sortField' => 'createdDate',
            'sortDirection' => 'DESC',
            'pageIndex' => 1,
            'pageSize' => 2,
        ], json_decode((string) $request->getBody(), true));
    }

    public function testDefaultQueryBodyIsPaginationOnly(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], $this->paginated([], 0)),
        ], $history);

        (new StubPaginatedCollection($ninety))->fetch();

        $this->assertSame(
            ['pageIndex' => 0, 'pageSize' => 2],
            json_decode((string) $history[0]['request']->getBody(), true)
        );
    }

    public function testSortAcceptsEnumFieldAndEnumDirection(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], $this->paginated([], 0)),
        ], $history);

        (new StubPaginatedCollection($ninety))
            ->sort(RockSortField::DUE_DATE, SortDirection::DESC)
            ->fetch();

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('dueDate', $body['sortField']);
        $this->assertSame('DESC', $body['sortDirection']);
    }

    // ── Paginated envelope (Issues / KPIs) ──────────────────────────────

    public function testPaginatedFetchHydratesItemsKeyedById(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], $this->paginated([$this->item('a1', 'One'), $this->item('a2', 'Two')], 7)),
        ], $history);

        $collection = (new StubPaginatedCollection($ninety))->fetch();

        $this->assertCount(2, $collection);
        $this->assertSame(7, $collection->totalCount());
        $this->assertInstanceOf(StubItem::class, $collection['a1']);
        $this->assertSame('One', $collection['a1']->get('name'));
        $this->assertSame('Two', $collection['a2']->get('name'));
        $this->assertFalse($collection->hasFetchedAll()); // full page + more available
    }

    public function testPaginatedFetchAllPagesUntilTotalCountReached(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], $this->paginated([$this->item('a1'), $this->item('a2')], 3)),
            new Response(200, [], $this->paginated([$this->item('a3')], 3)),
        ], $history);

        $collection = (new StubPaginatedCollection($ninety))->fetchAll();

        $this->assertCount(2, $history);
        $this->assertSame(0, json_decode((string) $history[0]['request']->getBody(), true)['pageIndex']);
        $this->assertSame(1, json_decode((string) $history[1]['request']->getBody(), true)['pageIndex']);
        $this->assertCount(3, $collection);
        $this->assertTrue($collection->hasFetchedAll());
    }

    public function testPaginatedFetchAllStopsAtTotalCountEvenOnFullPage(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], $this->paginated([$this->item('a1'), $this->item('a2')], 2)),
        ], $history);

        $collection = (new StubPaginatedCollection($ninety))->fetchAll();

        $this->assertCount(1, $history); // full page, but totalCount satisfied
        $this->assertCount(2, $collection);
    }

    // ── Bare-array shape (To-Dos) ───────────────────────────────────────

    public function testBareShapeUsesPageAndLowercaseOrder(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode([$this->item('b1')])),
        ], $history);

        $collection = new StubBareCollection($ninety);
        $collection->where('completed', false)
            ->sort('dueDate', SortDirection::DESC)
            ->fetch();

        $this->assertSame([
            'completed' => false,
            'sort' => 'dueDate',
            'order' => 'desc',      // lowercase for the To-Dos style
            'page' => 1,            // 1-based default
            'pageSize' => 2,
        ], json_decode((string) $history[0]['request']->getBody(), true));

        $this->assertCount(1, $collection);
        $this->assertSame('b1', $collection->first()->id());
    }

    public function testBareShapeFetchAllStopsOnShortPage(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode([$this->item('b1'), $this->item('b2')])),
            new Response(200, [], json_encode([$this->item('b3')])),
        ], $history);

        $collection = (new StubBareCollection($ninety))->fetchAll();

        $this->assertCount(2, $history);
        $this->assertSame(1, json_decode((string) $history[0]['request']->getBody(), true)['page']);
        $this->assertSame(2, json_decode((string) $history[1]['request']->getBody(), true)['page']);
        $this->assertCount(3, $collection);
        $this->assertSame(3, $collection->totalCount()); // no envelope → local count
    }

    // ── teamId-keyed map shape (Rocks) ──────────────────────────────────

    public function testTeamMapShapeFlattensAndGroups(): void
    {
        $history = [];
        $body = [
            'teamA' => [
                ['_id' => 'r1', 'title' => 'Rock 1', 'teamId' => 'teamA'],
                ['_id' => 'r2', 'title' => 'Rock 2', 'teamId' => 'teamA'],
            ],
            'teamB' => [
                ['_id' => 'r3', 'title' => 'Rock 3', 'teamId' => 'teamB'],
            ],
        ];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode($body)),
        ], $history);

        $collection = (new StubTeamMapCollection($ninety))->fetch();

        // Required sort defaults always present without any sort() call
        $requestBody = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('dueDate', $requestBody['sortField']);
        $this->assertSame('DESC', $requestBody['sortDirection']);
        $this->assertSame(0, $requestBody['pageIndex']);
        $this->assertSame(4, $requestBody['pageSize']);

        // Flattened into one collection keyed by _id
        $this->assertCount(3, $collection);
        $this->assertInstanceOf(StubWidget::class, $collection['r1']);
        $this->assertSame('Rock 3', $collection['r3']->get('title'));

        // Grouping preserved
        $grouped = $collection->groupedByTeam();
        $this->assertSame(['teamA', 'teamB'], array_keys($grouped));
        $this->assertCount(2, $grouped['teamA']);
        $this->assertCount(1, $grouped['teamB']);
        $this->assertSame('r3', $grouped['teamB'][0]->id());
    }

    // ── GET-list style (Teams) ──────────────────────────────────────────

    public function testGetViaCollectionUsesPlainGetWithNoBody(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode([$this->item('t1', 'Leadership'), $this->item('t2', 'Sales')])),
        ], $history);

        $collection = (new StubGetCollection($ninety))->fetch();

        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/v1/items', $request->getUri()->getPath());
        $this->assertSame('', (string) $request->getBody());
        $this->assertCount(2, $collection);
        $this->assertSame('Leadership', $collection['t1']->get('name'));
    }

    public function testGetViaFetchAllMakesSingleRequest(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode([$this->item('t1')])),
        ], $history);

        $collection = (new StubGetCollection($ninety))->fetchAll();

        $this->assertCount(1, $history);
        $this->assertCount(1, $collection);
        $this->assertTrue($collection->hasFetchedAll());
    }

    // ── Container behaviors ─────────────────────────────────────────────

    public function testIteratorCountableArrayAccessAndJson(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], $this->paginated([$this->item('a1', 'One'), $this->item('a2', 'Two')], 2)),
        ], $history);

        $collection = (new StubPaginatedCollection($ninety))->fetch();

        $seen = [];
        foreach ($collection as $id => $resource) {
            $seen[$id] = $resource->get('name');
        }
        $this->assertSame(['a1' => 'One', 'a2' => 'Two'], $seen);

        $this->assertSame(2, count($collection));
        $this->assertTrue(isset($collection['a1']));
        $this->assertFalse(isset($collection['zz']));
        $this->assertSame(['a1' => 'One', 'a2' => 'Two'], $collection->flatten('name'));

        $json = json_decode(json_encode($collection), true);
        $this->assertCount(2, $json);
        $this->assertSame('One', $json[0]['name']);
    }

    public function testConstructorRequiresResourceClass(): void
    {
        $this->expectException(\RuntimeException::class);
        new class(null) extends AbstractCollection {};
    }

    public function testStaticListResolvesCollectionThroughEntityMap(): void
    {
        Configuration::set('classMap.entity.stubitem', [
            'type' => 'resource',
            'resource' => StubItem::class,
            'collectionKey' => 'stubitems',
        ]);
        Configuration::set('classMap.entity.stubitems', [
            'type' => 'collection',
            'resourceKey' => 'stubitem',
            'collection' => StubPaginatedCollection::class,
        ]);

        $history = [];
        $ninety = $this->makeMockedConnection([], $history);

        $collection = StubItem::list($ninety);
        $this->assertInstanceOf(StubPaginatedCollection::class, $collection);
        $this->assertSame($ninety, $collection->getConnection());
    }
}
