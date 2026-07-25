<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Entity\Collection\TeamCollection;
use Jcolombo\NinetyApiPhp\Entity\Resource\Team;
use Jcolombo\NinetyApiPhp\Entity\Resource\User;

/**
 * Exact-spec coverage for the read-only domains:
 *   GET /teams      — the ONLY Teams endpoint (bare array of {id, name})
 *   GET /users/{id} — the ONLY Users endpoint
 *
 * Every other verb on Team/User is guarded: FATAL error, zero network.
 */
class TeamUserResourceTest extends TestCase
{
    // ── GET /teams ──────────────────────────────────────────────────────

    public function testTeamsListIsPlainGetWithNoBody(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode([
                ['id' => '507f1f77bcf86cd799439011', 'name' => 'Leadership'],
                ['id' => '507f1f77bcf86cd799439012', 'name' => 'Sales'],
            ])),
        ], $history);

        $teams = $ninety->teams();
        $this->assertInstanceOf(TeamCollection::class, $teams);

        $teams->fetch();

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/v1/teams', $request->getUri()->getPath());
        $this->assertSame('', $request->getUri()->getQuery()); // no query DTO exists
        $this->assertSame('', (string) $request->getBody());

        $this->assertCount(2, $teams);
        $leadership = $teams['507f1f77bcf86cd799439011'];
        $this->assertInstanceOf(Team::class, $leadership);
        $this->assertSame('Leadership', $leadership->get('name'));
        $this->assertSame('Sales', $teams['507f1f77bcf86cd799439012']->get('name'));
    }

    public function testTeamsFetchAllMakesSingleRequest(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode([
                ['id' => 't1', 'name' => 'Only team'],
            ])),
        ], $history);

        $teams = $ninety->teams()->fetchAll();

        $this->assertCount(1, $history); // GET list — no paging loop
        $this->assertCount(1, $teams);
        $this->assertTrue($teams->hasFetchedAll());
    }

    // ── Team guard rails (API exposes list only) ────────────────────────

    public function testTeamCrudVerbsAreGuardedWithoutNetwork(): void
    {
        Configuration::set('error.handlers.fatal', ['echo']);
        $this->expectOutputRegex(
            '/(?s)Team does not support fetch\(\).*'
            . 'Team does not support create\(\).*'
            . 'Team does not support update\(\).*'
            . 'Team does not support delete\(\)/'
        );

        $history = [];
        $ninety = $this->makeMockedConnection([], $history);

        $team = new Team($ninety);
        $team->fetch('507f1f77bcf86cd799439011');
        $team->set('name', 'New Team')->create();
        $team->update();
        $this->assertFalse($team->delete());

        $this->assertCount(0, $history);
    }

    // ── GET /users/{id} ─────────────────────────────────────────────────

    public function testUserFetchHydratesResponseDto(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode([
                'id' => '507f1f77bcf86cd799439012',
                'primaryEmail' => 'jane.doe@example.com',
                'firstName' => 'Jane',
                'lastName' => 'Doe',
            ])),
        ], $history);

        $user = $ninety->users();
        $this->assertInstanceOf(User::class, $user);

        $user->fetch('507f1f77bcf86cd799439012');

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/v1/users/507f1f77bcf86cd799439012', $request->getUri()->getPath());

        $this->assertSame('507f1f77bcf86cd799439012', $user->id());
        $this->assertSame('jane.doe@example.com', $user->get('primaryEmail'));
        $this->assertSame('Jane', $user->get('firstName'));
        $this->assertSame('Doe', $user->get('lastName'));
    }

    // ── User guard rails (fetch-only resource) ──────────────────────────

    public function testUserMutationVerbsAreGuardedWithoutNetwork(): void
    {
        Configuration::set('error.handlers.fatal', ['echo']);
        $this->expectOutputRegex(
            '/(?s)User does not support create\(\).*'
            . 'User does not support update\(\).*'
            . 'User does not support delete\(\)/'
        );

        $history = [];
        $ninety = $this->makeMockedConnection([], $history);

        $user = new User($ninety);
        $user->hydrate(['id' => '507f1f77bcf86cd799439012', 'firstName' => 'Jane']);

        $user->set('firstName', 'Janet');
        $user->create();
        $user->update();
        $this->assertFalse($user->delete());

        $this->assertCount(0, $history);
    }
}
