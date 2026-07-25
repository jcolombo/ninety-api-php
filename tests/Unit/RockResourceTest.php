<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use Jcolombo\NinetyApiPhp\Entity\Collection\RockCollection;
use Jcolombo\NinetyApiPhp\Entity\Resource\Milestone;
use Jcolombo\NinetyApiPhp\Entity\Resource\Rock;
use Jcolombo\NinetyApiPhp\Enum\RockLevelCode;
use Jcolombo\NinetyApiPhp\Enum\RockQuarter;
use Jcolombo\NinetyApiPhp\Enum\RockSortField;
use Jcolombo\NinetyApiPhp\Enum\RockStatusCode;
use Jcolombo\NinetyApiPhp\Enum\SortDirection;

/**
 * Exact-spec coverage for the 5 Rocks operations:
 *   POST /rocks/query (teamId-keyed map), POST /rocks (201 → array),
 *   GET /rocks/{id}, PATCH /rocks/{id}, DELETE /rocks/{id} (200 → entity)
 */
class RockResourceTest extends TestCase
{
    private function rockBody(array $overrides = []): array
    {
        return array_merge([
            '_id' => '507f1f77bcf86cd799439013',
            'userId' => '507f1f77bcf86cd799439012',
            'teamId' => '507f1f77bcf86cd799439011',
            'companyId' => '507f1f77bcf86cd799439015',
            'title' => 'Launch new customer onboarding flow',
            'description' => 'Redesign the onboarding wizard to reduce drop-off by 20%',
            'archived' => false,
            'deleted' => false,
            'completed' => false,
            'dueDate' => '2026-06-30T23:59:59.000Z',
            'statusCode' => 'ON_TRACK',
            'levelCode' => 'USER',
            'quarter' => 'Q2',
            'futureScope' => 'Current',
            'createdBy' => 'jane.doe@example.com',
            'createdDate' => '2026-01-15T09:00:00.000Z',
            'updatedAt' => '2026-03-01T14:30:00.000Z',
            'followers' => ['507f1f77bcf86cd799439012'],
            'additionalTeamIds' => [],
            'dueDateQuarter' => '2026 Q2',
        ], $overrides);
    }

    // ── POST /rocks/query (teamId-keyed map response) ───────────────────

    public function testQuerySendsRequiredDtoDefaultsWithoutBoilerplate(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode([
                '507f1f77bcf86cd799439011' => [$this->rockBody()],
            ])),
        ], $history);

        $rocks = $ninety->rocks();
        $this->assertInstanceOf(RockCollection::class, $rocks);

        $rocks->fetch();

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/rocks/query', $request->getUri()->getPath());
        // GetRocksQueryDTO REQUIRES all four fields — SDK supplies API defaults
        $this->assertSame([
            'sortField' => 'dueDate',
            'sortDirection' => 'DESC',
            'pageIndex' => 0,
            'pageSize' => 10,
        ], json_decode((string) $request->getBody(), true));
    }

    public function testQueryUnwrapsTeamIdKeyedMapAndPreservesGrouping(): void
    {
        $teamA = '507f1f77bcf86cd799439011';
        $teamB = '507f1f77bcf86cd799439021';

        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode([
                $teamA => [
                    $this->rockBody(),
                    $this->rockBody(['_id' => 'aaa000000000000000000002', 'title' => 'Second A-team rock']),
                ],
                $teamB => [
                    $this->rockBody(['_id' => 'bbb000000000000000000003', 'teamId' => $teamB, 'statusCode' => 'OFF_TRACK']),
                ],
            ])),
        ], $history);

        $rocks = $ninety->rocks()
            ->where('statusCode', RockStatusCode::ON_TRACK)
            ->where('futureScope', 'all')
            ->search('onboarding')
            ->sort(RockSortField::TITLE, SortDirection::ASC)
            ->limit(2, 50)
            ->fetch();

        $request = $history[0]['request'];
        $this->assertSame([
            'sortField' => 'title',        // sort() overrides the DTO defaults
            'sortDirection' => 'ASC',
            'statusCode' => 'ON_TRACK',    // enum serialized
            'futureScope' => 'all',        // query-only pseudo-scope accepted raw
            'searchText' => 'onboarding',
            'pageIndex' => 2,
            'pageSize' => 50,
        ], json_decode((string) $request->getBody(), true));

        // Flattened across teams…
        $this->assertCount(3, $rocks);
        $first = $rocks['507f1f77bcf86cd799439013'];
        $this->assertInstanceOf(Rock::class, $first);
        $this->assertSame(RockStatusCode::ON_TRACK, $first->get('statusCode'));
        $this->assertSame(
            RockStatusCode::OFF_TRACK,
            $rocks['bbb000000000000000000003']->get('statusCode')
        );

        // …with the teamId grouping preserved
        $grouped = $rocks->groupedByTeam();
        $this->assertSame([$teamA, $teamB], array_keys($grouped));
        $this->assertCount(2, $grouped[$teamA]);
        $this->assertCount(1, $grouped[$teamB]);
        $this->assertSame('Second A-team rock', $grouped[$teamA][1]->get('title'));
    }

    public function testFetchAllPagesTeamMapUntilShortPage(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode([
                'teamA00000000000000000001' => [
                    $this->rockBody(['_id' => 'r1']),
                    $this->rockBody(['_id' => 'r2']),
                ],
            ])),
            new Response(200, [], json_encode([
                'teamA00000000000000000001' => [
                    $this->rockBody(['_id' => 'r3']),
                ],
            ])),
        ], $history);

        $rocks = $ninety->rocks()->limit(null, 2)->fetchAll();

        // teamMap has no totalCount envelope — pages until a short page
        $this->assertCount(2, $history);
        $this->assertSame(0, json_decode((string) $history[0]['request']->getBody(), true)['pageIndex']);
        $this->assertSame(1, json_decode((string) $history[1]['request']->getBody(), true)['pageIndex']);
        $this->assertCount(3, $rocks);
        $this->assertTrue($rocks->hasFetchedAll());
    }

    // ── POST /rocks (201 → ARRAY of RockResponseDTO) ────────────────────

    public function testCreateWrapsPayloadAndHydratesFromArrayResponse(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(201, [], json_encode([$this->rockBody()])), // array, per swagger
        ], $history);

        $rock = new Rock($ninety);
        $rock->set('teamId', '507f1f77bcf86cd799439011')
            ->set('title', 'Launch new customer onboarding flow')
            ->set('dueDate', '2026-06-30T23:59:59.000Z')
            ->set('statusCode', RockStatusCode::ON_TRACK)
            ->set('levelCode', RockLevelCode::USER)
            ->set('quarter', RockQuarter::Q2)
            ->set('description', 'Redesign the onboarding wizard to reduce drop-off by 20%')
            ->addCreatorToFollowers();

        $rock->create();

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/rocks', $request->getUri()->getPath());
        // CreateRockDTO wrapper: {rock: {...}, addCreatorToFollowersList}
        $this->assertSame([
            'rock' => [
                'teamId' => '507f1f77bcf86cd799439011',
                'title' => 'Launch new customer onboarding flow',
                'dueDate' => '2026-06-30T23:59:59.000Z', // millisecond-UTC wire format via DateTimeImmutable
                'statusCode' => 'ON_TRACK',
                'levelCode' => 'USER',
                'quarter' => 'Q2',
                'description' => 'Redesign the onboarding wizard to reduce drop-off by 20%',
            ],
            'addCreatorToFollowersList' => true,
        ], json_decode((string) $request->getBody(), true));

        // 201 array response — hydrated from its first element
        $this->assertSame('507f1f77bcf86cd799439013', $rock->id());
        $this->assertSame(RockQuarter::Q2, $rock->get('quarter'));
        $this->assertFalse($rock->isDirty());
    }

    public function testCreateDefaultsAddCreatorToFollowersListFalse(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(201, [], json_encode([$this->rockBody()])),
        ], $history);

        $rock = new Rock($ninety);
        $rock->set('teamId', '507f1f77bcf86cd799439011')
            ->set('title', 'Launch new customer onboarding flow')
            ->set('dueDate', '2026-06-30T23:59:59.000Z')
            ->set('statusCode', 'ON_TRACK')     // raw strings accepted too
            ->set('levelCode', 'USER')
            ->set('quarter', 'Q2')
            ->create();

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertFalse($body['addCreatorToFollowersList']);
        $this->assertArrayNotHasKey('addCreatorToFollowersList', $body['rock']);
    }

    // ── GET /rocks/{id} ─────────────────────────────────────────────────

    public function testFetchHydratesResponseDtoWithUnderscoreIdField(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode($this->rockBody())),
        ], $history);

        $rock = (new Rock($ninety))->fetch('507f1f77bcf86cd799439013');

        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/v1/rocks/507f1f77bcf86cd799439013', $request->getUri()->getPath());

        $this->assertSame('507f1f77bcf86cd799439013', $rock->id()); // from `_id`
        $this->assertSame('507f1f77bcf86cd799439013', $rock->get('_id'));
        $this->assertSame(RockStatusCode::ON_TRACK, $rock->get('statusCode'));
        $this->assertSame(RockLevelCode::USER, $rock->get('levelCode'));
        $this->assertSame(RockQuarter::Q2, $rock->get('quarter'));
        $this->assertInstanceOf(\DateTimeImmutable::class, $rock->get('dueDate'));
        $this->assertSame(['507f1f77bcf86cd799439012'], $rock->get('followers'));
        $this->assertFalse($rock->isDirty());
    }

    // ── PATCH /rocks/{id} ───────────────────────────────────────────────

    public function testUpdatePatchesDirtyWritableFieldsOnly(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode(
                $this->rockBody(['title' => 'Renamed rock', 'archived' => true, 'statusCode' => 'DONE'])
            )),
        ], $history);

        $rock = new Rock($ninety);
        $rock->hydrate($this->rockBody());

        $rock->set('title', 'Renamed rock')
            ->set('archived', true)                    // update-DTO-only field
            ->set('statusCode', RockStatusCode::DONE)
            ->set('createdBy', 'hacker@example.com');  // READONLY — never sent
        $rock->update();

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('PATCH', $request->getMethod());
        $this->assertSame('/v1/rocks/507f1f77bcf86cd799439013', $request->getUri()->getPath());
        $this->assertSame([
            'title' => 'Renamed rock',
            'archived' => true,
            'statusCode' => 'DONE',
        ], json_decode((string) $request->getBody(), true));

        $this->assertSame(RockStatusCode::DONE, $rock->get('statusCode'));
        $this->assertFalse($rock->isDirty());
    }

    // ── DELETE /rocks/{id} (200 → the deleted Rock, NOT 204) ───────────

    public function testDeleteReturnsTrueAndRehydratesDeletedEntity(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode($this->rockBody(['deleted' => true]))),
        ], $history);

        $rock = new Rock($ninety);
        $rock->hydrate($this->rockBody());
        $this->assertFalse($rock->get('deleted'));

        $this->assertTrue($rock->delete());

        $request = $history[0]['request'];
        $this->assertSame('DELETE', $request->getMethod());
        $this->assertSame('/v1/rocks/507f1f77bcf86cd799439013', $request->getUri()->getPath());
        $this->assertSame('', (string) $request->getBody());

        // 200 body — the soft-deleted Rock stays readable with deleted=true
        $this->assertTrue($rock->get('deleted'));
        $this->assertSame('507f1f77bcf86cd799439013', $rock->id());
        $this->assertSame('Launch new customer onboarding flow', $rock->get('title'));
    }

    // ── milestones relation ─────────────────────────────────────────────

    public function testMilestonesRelationHydratesTypedEntities(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode($this->rockBody([
                'milestones' => [
                    [
                        '_id' => '507f1f77bcf86cd799439014',
                        'rockId' => '507f1f77bcf86cd799439013',
                        'teamId' => '507f1f77bcf86cd799439011',
                        'title' => 'Complete UX wireframes',
                        'dueDate' => '2026-05-15T23:59:59.000Z',
                        'isDone' => false,
                    ],
                    [
                        '_id' => '507f1f77bcf86cd799439024',
                        'rockId' => '507f1f77bcf86cd799439013',
                        'teamId' => '507f1f77bcf86cd799439011',
                        'title' => 'Ship beta to 10 customers',
                        'dueDate' => '2026-06-15T23:59:59.000Z',
                        'isDone' => true,
                    ],
                ],
            ]))),
        ], $history);

        $rock = (new Rock($ninety))->fetch('507f1f77bcf86cd799439013');

        $milestones = $rock->milestones();
        $this->assertCount(2, $milestones);
        $this->assertContainsOnlyInstancesOf(Milestone::class, $milestones);
        $this->assertSame('507f1f77bcf86cd799439014', $milestones[0]->id());
        $this->assertSame('Complete UX wireframes', $milestones[0]->get('title'));
        $this->assertTrue($milestones[1]->get('isDone'));
        $this->assertSame($ninety, $milestones[0]->getConnection());
    }

    public function testMilestonesRelationEmptyWhenAbsent(): void
    {
        $rock = new Rock();
        $rock->hydrate($this->rockBody());
        $this->assertSame([], $rock->milestones());
    }

    // ── classMap wiring ─────────────────────────────────────────────────

    public function testListResolvesRockCollectionThroughEntityMap(): void
    {
        $collection = Rock::list();
        $this->assertInstanceOf(RockCollection::class, $collection);
        $this->assertSame('rocks', $collection->apiPath());
    }
}
