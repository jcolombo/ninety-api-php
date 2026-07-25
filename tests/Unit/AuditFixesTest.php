<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Entity\Resource\Issue;
use Jcolombo\NinetyApiPhp\Entity\Resource\Milestone;
use Jcolombo\NinetyApiPhp\Entity\Resource\Rock;
use Jcolombo\NinetyApiPhp\Entity\Resource\Todo;
use Jcolombo\NinetyApiPhp\Enum\IntervalCode;
use Jcolombo\NinetyApiPhp\Ninety;
use Jcolombo\NinetyApiPhp\Utility\HttpMethod;
use Jcolombo\NinetyApiPhp\Utility\RequestAbstraction;

/**
 * Regression coverage for audit-loop-1 fixes (see the task's audit-loop-1.md):
 * token-scoped cache keys, UPDATEONLY create exclusions, where() alias
 * resolution, Rock create batch, connection guards, config list merges.
 */
class AuditFixesTest extends TestCase
{
    // ── Token-scoped cache keys ─────────────────────────────────────────

    public function testCacheKeyIsScopedByToken(): void
    {
        $request = new RequestAbstraction(HttpMethod::GET, 'users/507f1f77bcf86cd799439011');

        $tokenA = $request->makeCacheKey('token-aaaaa');
        $tokenB = $request->makeCacheKey('token-bbbbb');
        $unscoped = $request->makeCacheKey();

        $this->assertNotSame($tokenA, $tokenB);
        $this->assertNotSame($tokenA, $unscoped);
        // Deterministic per token
        $this->assertSame($tokenA, $request->makeCacheKey('token-aaaaa'));
        // The raw token never appears in the key
        $this->assertStringNotContainsString('token-aaaaa', $tokenA);
    }

    // ── Connection identity includes the base URL ───────────────────────

    public function testConnectSameTokenDifferentUrlYieldsDistinctInstances(): void
    {
        $a = Ninety::connect('same-token-12345', 'https://api.public.ninety.io/v1');
        $b = Ninety::connect('same-token-12345', 'https://sandbox.example.test/v1');
        $again = Ninety::connect('same-token-12345', 'https://api.public.ninety.io/v1');

        $this->assertNotSame($a, $b);
        $this->assertSame($a, $again);

        // disconnect(token) drops every URL variant for that token
        Ninety::disconnect('same-token-12345');
        $fresh = Ninety::connect('same-token-12345', 'https://api.public.ninety.io/v1');
        $this->assertNotSame($a, $fresh);
    }

    // ── UPDATEONLY fields never ride in create payloads ─────────────────

    public function testIssueCreateExcludesUpdateOnlyFields(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(201, [], json_encode(['id' => '507f1f77bcf86cd799439011'])),
        ], $history);

        (new Issue($ninety))
            ->set('title', 'Issue A')
            ->set('teamId', '507f1f77bcf86cd799439013')
            ->set('interval', IntervalCode::SHORT_TERM)
            ->set('completed', true) // update-only per swagger
            ->create();

        $sent = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertArrayNotHasKey('completed', $sent);
        $this->assertSame('SHORT_TERM', $sent['interval']);
    }

    public function testIssueUpdateStillSendsCompleted(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode(['id' => '507f1f77bcf86cd799439011', 'completed' => true])),
        ], $history);

        $issue = new Issue($ninety);
        $issue->hydrate(['id' => '507f1f77bcf86cd799439011', 'completed' => false]);
        $issue->set('completed', true)->update();

        $sent = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame(['completed' => true], $sent);
    }

    public function testTodoCreateExcludesUpdateOnlyFields(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(201, [], json_encode(['id' => '507f1f77bcf86cd799439021'])),
        ], $history);

        (new Todo($ninety))
            ->set('title', 'Do the thing')
            ->set('completed', true) // update-only
            ->set('archived', true)  // update-only
            ->create();

        $sent = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertArrayNotHasKey('completed', $sent);
        $this->assertArrayNotHasKey('archived', $sent);
        $this->assertSame('Do the thing', $sent['title']);
    }

    public function testRockCreateExcludesUpdateOnlyFields(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(201, [], json_encode([['_id' => '665f1a2b3c4d5e6f70819aa1']])),
        ], $history);

        (new Rock($ninety))
            ->set('teamId', '507f1f77bcf86cd799439011')
            ->set('title', 'Q3 rock')
            ->set('dueDate', '2026-09-30T23:59:59.000Z')
            ->set('statusCode', 'ON_TRACK')
            ->set('levelCode', 'USER')
            ->set('quarter', 'Q3')
            ->set('archived', true)                       // update-only
            ->set('userId', '507f1f77bcf86cd799439012')   // update-only (owner comes from JWT on create)
            ->create();

        $sent = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertArrayNotHasKey('archived', $sent['rock']);
        $this->assertArrayNotHasKey('userId', $sent['rock']);
    }

    public function testMilestoneCreateExcludesUpdateOnlyFields(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(201, [], json_encode(['_id' => '665f1a2b3c4d5e6f70819bb1'])),
        ], $history);

        (new Milestone($ninety))
            ->set('rockId', '665f1a2b3c4d5e6f70819aa1')
            ->set('teamId', '507f1f77bcf86cd799439011')
            ->set('title', 'Milestone A')
            ->set('dueDate', '2026-08-15T00:00:00.000Z')
            ->set('ownedByUserId', '507f1f77bcf86cd799439012') // update-only
            ->set('followers', ['507f1f77bcf86cd799439012'])   // update-only
            ->create();

        $sent = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertArrayNotHasKey('ownedByUserId', $sent);
        $this->assertArrayNotHasKey('followers', $sent);
    }

    // ── where() resolves resource aliases ───────────────────────────────

    public function testWhereResolvesIssueIntervalAliasToIntervalCode(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode(['items' => [], 'totalCount' => 0])),
        ], $history);

        $ninety->issues()->where('interval', IntervalCode::LONG_TERM)->fetch();

        $sent = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertArrayNotHasKey('interval', $sent);
        $this->assertSame('LONG_TERM', $sent['intervalCode']);
    }

    // ── Rock create batch is preserved ──────────────────────────────────

    public function testRockCreateKeepsFullBatchAccessible(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(201, [], json_encode([
                ['_id' => '665f1a2b3c4d5e6f70819aa1', 'title' => 'Company rock', 'teamId' => 'team-1'],
                ['_id' => '665f1a2b3c4d5e6f70819aa2', 'title' => 'Company rock', 'teamId' => 'team-2'],
            ])),
        ], $history);

        $rock = (new Rock($ninety))
            ->set('teamId', 'team-1')
            ->set('title', 'Company rock')
            ->set('dueDate', '2026-09-30T23:59:59.000Z')
            ->set('statusCode', 'ON_TRACK')
            ->set('levelCode', 'COMPANY')
            ->set('quarter', 'Q3');
        $rock->create();

        // Entity hydrates from the first element…
        $this->assertSame('665f1a2b3c4d5e6f70819aa1', $rock->id());
        // …and the full 201 array stays accessible.
        $batch = $rock->createdRocks();
        $this->assertCount(2, $batch);
        $this->assertSame('665f1a2b3c4d5e6f70819aa2', $batch[1]->id());
        $this->assertSame('team-2', $batch[1]->get('teamId'));
    }

    // ── Connection guards (no TypeError deep in Request) ────────────────

    public function testResourceWithoutConnectionFailsSafely(): void
    {
        Configuration::set('error.handlers.fatal', ['echo']);
        $this->expectOutputRegex('/no connection bound/');

        $issue = new Issue();
        $issue->fetch('507f1f77bcf86cd799439011');
        $issue->set('title', 'x')->create();
        $this->assertNull($issue->id()); // no crash, no network
    }

    public function testCollectionWithoutConnectionFailsSafely(): void
    {
        Configuration::set('error.handlers.fatal', ['echo']);
        $this->expectOutputRegex('/no connection bound/');

        $collection = Issue::list();
        $collection->fetch();
        $this->assertCount(0, $collection);
    }

    // ── clearResults() ──────────────────────────────────────────────────

    public function testClearResultsDropsDataButKeepsFilters(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode(['items' => [['id' => 'a1', 'title' => 'One']], 'totalCount' => 1])),
            new Response(200, [], json_encode(['items' => [['id' => 'b2', 'title' => 'Two']], 'totalCount' => 1])),
        ], $history);

        $issues = $ninety->issues()->where('teamId', 'team-1');
        $issues->fetch();
        $this->assertCount(1, $issues);

        $issues->clearResults();
        $this->assertCount(0, $issues);
        $this->assertSame(0, $issues->totalCount());

        $issues->fetch();
        $this->assertCount(1, $issues);
        $this->assertNotNull($issues['b2'] ?? null);

        // The where() filter survived clearResults()
        $secondBody = json_decode((string) $history[1]['request']->getBody(), true);
        $this->assertSame('team-1', $secondBody['teamId']);
    }

    // ── Config merge: override lists replace, maps merge ────────────────

    public function testConfigListOverridesReplaceInsteadOfIndexMerge(): void
    {
        $dir = $this->makeTempDir();
        $file = $dir . DIRECTORY_SEPARATOR . 'override.json';
        file_put_contents($file, json_encode([
            'error' => ['handlers' => ['fatal' => ['log']]],
        ]));

        try {
            Configuration::load($file);
            // Default is ['log','echo'] — a shorter override list fully wins.
            $this->assertSame(['log'], Configuration::get('error.handlers.fatal'));
            // Sibling keys under the same map are untouched.
            $this->assertNotNull(Configuration::get('error.handlers.warn'));
        } finally {
            $this->removeDir($dir);
        }
    }

    // ── Hydration never throws on malformed datetimes ───────────────────

    public function testHydrateSurvivesMalformedDatetime(): void
    {
        $issue = new Issue();
        $issue->hydrate([
            'id' => '507f1f77bcf86cd799439011',
            'title' => 'Bad dates',
            'createdDate' => 'not-a-real-date',
            'completedDate' => '',
        ]);

        $this->assertSame('507f1f77bcf86cd799439011', $issue->id());
        $this->assertSame('Bad dates', $issue->get('title'));
        $this->assertNull($issue->get('createdDate'));
    }
}
