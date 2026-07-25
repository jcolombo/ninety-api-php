<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Entity\Resource\Milestone;

/**
 * Exact-spec coverage for the 3 Milestones operations:
 *   POST /milestones (201), GET /milestones/{id}, PATCH /milestones/{id}
 *
 * The Milestones domain has NO delete and NO query/list endpoint — delete()
 * is guarded (FATAL, zero network).
 */
class MilestoneResourceTest extends TestCase
{
    private function milestoneBody(array $overrides = []): array
    {
        return array_merge([
            '_id' => '507f1f77bcf86cd799439014',
            'companyId' => '507f1f77bcf86cd799439015',
            'rockId' => '507f1f77bcf86cd799439013',
            'teamId' => '507f1f77bcf86cd799439011',
            'ownedByUserId' => '507f1f77bcf86cd799439012',
            'title' => 'Complete UX wireframes',
            'description' => 'Deliver final wireframes for review in Figma',
            'dueDate' => '2026-05-15T23:59:59.000Z',
            'isDone' => false,
            'isDeleted' => false,
            'userOrdinal' => 0,
            'followers' => ['507f1f77bcf86cd799439012'],
            'createdBy' => '507f1f77bcf86cd799439012',
            'createdDate' => '2026-01-15T09:00:00.000Z',
            'updatedAt' => '2026-03-01T14:30:00.000Z',
        ], $overrides);
    }

    // ── POST /milestones (201) ──────────────────────────────────────────

    public function testCreateSendsCreateMilestoneDtoAndHydrates201(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(201, [], json_encode($this->milestoneBody())),
        ], $history);

        $milestone = new Milestone($ninety);
        $milestone->set('rockId', '507f1f77bcf86cd799439013')
            ->set('title', 'Complete UX wireframes')
            ->set('dueDate', '2026-05-15T23:59:59.000Z')
            ->set('teamId', '507f1f77bcf86cd799439011')
            ->set('description', 'Deliver final wireframes for review in Figma')
            ->set('userOrdinal', 0);

        $milestone->create();

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/milestones', $request->getUri()->getPath());
        $this->assertSame([
            'rockId' => '507f1f77bcf86cd799439013',
            'title' => 'Complete UX wireframes',
            'dueDate' => '2026-05-15T23:59:59.000Z', // millisecond-UTC wire format via DateTimeImmutable
            'teamId' => '507f1f77bcf86cd799439011',
            'description' => 'Deliver final wireframes for review in Figma',
            'userOrdinal' => 0,
        ], json_decode((string) $request->getBody(), true));

        $this->assertSame('507f1f77bcf86cd799439014', $milestone->id()); // from `_id`
        $this->assertFalse($milestone->isDirty());
    }

    // ── GET /milestones/{id} ────────────────────────────────────────────

    public function testFetchHydratesResponseDto(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode($this->milestoneBody())),
        ], $history);

        $milestone = (new Milestone($ninety))->fetch('507f1f77bcf86cd799439014');

        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/v1/milestones/507f1f77bcf86cd799439014', $request->getUri()->getPath());

        $this->assertSame('507f1f77bcf86cd799439014', $milestone->id());
        $this->assertSame('Complete UX wireframes', $milestone->get('title'));
        $this->assertSame('507f1f77bcf86cd799439013', $milestone->get('rockId'));
        $this->assertFalse($milestone->get('isDone'));
        $this->assertFalse($milestone->get('isDeleted'));
        $this->assertSame(0, $milestone->get('userOrdinal'));
        $this->assertSame(['507f1f77bcf86cd799439012'], $milestone->get('followers'));
        $this->assertInstanceOf(\DateTimeImmutable::class, $milestone->get('dueDate'));
        $this->assertFalse($milestone->isDirty());
    }

    // ── PATCH /milestones/{id} ──────────────────────────────────────────

    public function testUpdateExcludesCreateOnlyFieldsFromPatch(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode($this->milestoneBody([
                'title' => 'Wireframes signed off',
                'isDone' => true,
                'completedDate' => '2026-05-10T16:00:00.000Z',
            ]))),
        ], $history);

        $milestone = new Milestone($ninety);
        $milestone->hydrate($this->milestoneBody());

        $milestone->set('title', 'Wireframes signed off')
            ->set('isDone', true)
            ->set('completedDate', '2026-05-10T16:00:00.000Z') // required when isDone=true
            ->set('rockId', 'aaa000000000000000000099')  // CREATEONLY — a Milestone
            ->set('teamId', 'bbb000000000000000000099'); // cannot move via PATCH
        $milestone->update();

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('PATCH', $request->getMethod());
        $this->assertSame('/v1/milestones/507f1f77bcf86cd799439014', $request->getUri()->getPath());
        $this->assertSame([
            'title' => 'Wireframes signed off',
            'isDone' => true,
            'completedDate' => '2026-05-10T16:00:00.000Z',
        ], json_decode((string) $request->getBody(), true));

        $this->assertTrue($milestone->get('isDone'));
    }

    // ── DELETE guard rail (no such endpoint in the API) ─────────────────

    public function testDeleteIsGuardedWithoutNetwork(): void
    {
        Configuration::set('error.handlers.fatal', ['echo']);
        $this->expectOutputRegex('/Milestone does not support delete\(\)/');

        $history = [];
        $ninety = $this->makeMockedConnection([], $history);

        $milestone = new Milestone($ninety);
        $milestone->hydrate($this->milestoneBody());

        $this->assertFalse($milestone->delete());
        $this->assertCount(0, $history);
    }
}
