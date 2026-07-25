<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use Jcolombo\NinetyApiPhp\Cache\Cache;
use Jcolombo\NinetyApiPhp\Cache\ScrubCache;
use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Entity\Resource\Issue;
use Jcolombo\NinetyApiPhp\Entity\Resource\Kpi;
use Jcolombo\NinetyApiPhp\Enum\IntervalCode;
use Jcolombo\NinetyApiPhp\Tests\Support\StubBareCollection;
use Jcolombo\NinetyApiPhp\Tests\Support\StubCappedCollection;
use Jcolombo\NinetyApiPhp\Tests\Support\StubGetCollection;
use Jcolombo\NinetyApiPhp\Tests\Support\StubItem;
use Jcolombo\NinetyApiPhp\Tests\Support\StubPaginatedCollection;
use Jcolombo\NinetyApiPhp\Tests\Support\StubTeamMapCollection;
use Jcolombo\NinetyApiPhp\Tests\Support\StubWidget;
use Jcolombo\NinetyApiPhp\Utility\HttpMethod;
use Jcolombo\NinetyApiPhp\Utility\RateLimiter;
use Jcolombo\NinetyApiPhp\Utility\RequestAbstraction;
use Jcolombo\NinetyApiPhp\Utility\RequestResponse;

/**
 * Regression coverage for audit-loop-2 fixes (see the task's audit-loop-2.md):
 * hostile-hydration safety, pagination loop guards, URL encoding, rate-limit
 * edge inputs, and token-scoped cache invalidation.
 */
class AuditLoop2Test extends TestCase
{
    // ── Enum hydration never throws ─────────────────────────────────────

    public function testEnumHydrationWithIntegerValueDoesNotThrow(): void
    {
        $widget = new StubWidget();
        // A string-backed enum receiving a JSON number previously raised an
        // uncaught TypeError from tryFrom() under strict_types.
        $widget->hydrate(['_id' => 'w1', 'statusCode' => 3]);

        $this->assertSame(3, $widget->get('statusCode'));
    }

    // ── Strict boolean hydration ────────────────────────────────────────

    public function testBooleanHydrationParsesStringForms(): void
    {
        $item = new StubItem();

        $item->hydrate(['id' => 'a', 'completed' => 'false']);
        $this->assertFalse($item->get('completed'));

        $item->hydrate(['id' => 'a', 'completed' => '0']);
        $this->assertFalse($item->get('completed'));

        $item->hydrate(['id' => 'a', 'completed' => 'true']);
        $this->assertTrue($item->get('completed'));

        $item->hydrate(['id' => 'a', 'completed' => 1]);
        $this->assertTrue($item->get('completed'));
    }

    // ── Whitespace-only bodies decode as absent ─────────────────────────

    public function testWhitespaceOnlyBodyDecodesToNull(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], " \r\n "),
        ], $history);

        $response = $ninety->request(HttpMethod::GET, 'items/abc');

        $this->assertTrue($response->success);
        $this->assertNull($response->body);
    }

    // ── Body-less POSTs to …/query classify as reads ────────────────────

    public function testNullPayloadPostToQueryPathClassifiesAsQuery(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], '[]'),
        ], $history);

        $response = $ninety->request(HttpMethod::POST, 'issues/query');

        $this->assertTrue($response->request->isQueryPost());
        $this->assertFalse($response->request->isMutation());
        $this->assertSame([], $response->request->body);
    }

    // ── Path-segment URL encoding ───────────────────────────────────────

    public function testResourceIdsAreUrlEncodedInPaths(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode(['id' => 'abc'])),
        ], $history);

        (new StubItem($ninety))->fetch('abc/def?x=1');

        $this->assertSame(
            '/v1/items/abc%2Fdef%3Fx%3D1',
            $history[0]['request']->getUri()->getPath()
        );
        $this->assertSame('', $history[0]['request']->getUri()->getQuery());
    }

    public function testKpiIdIsUrlEncodedInSubResourcePaths(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(204, [], ''),
        ], $history);

        (new Kpi($ninety))->forId('k id/1')->deleteScore('2024-01-01T00:00:00.000Z');

        $this->assertSame(
            '/v1/scorecard/kpis/k%20id%2F1/scores/2024-01-01T00%3A00%3A00.000Z',
            $history[0]['request']->getUri()->getPath()
        );
    }

    // ── Rate limiter edge inputs ────────────────────────────────────────

    public function testRateLimiterSurvivesBudgetSmallerThanSafetyBuffer(): void
    {
        // perMinute <= safetyBuffer previously tripped min([]) → ValueError.
        Configuration::set('rateLimit.perMinute', 0);
        Configuration::set('rateLimit.perHour', 0);
        Configuration::set('rateLimit.safetyBuffer', 5);
        Configuration::set('rateLimit.minDelayMs', 0);

        RateLimiter::waitIfNeeded('conn-x');

        $this->assertNull(RateLimiter::getRetryAfter('conn-x'));
    }

    public function testRetryAfterIsCappedByConfig(): void
    {
        Configuration::set('rateLimit.maxRetryAfterSeconds', 2);

        RateLimiter::updateFromHeaders('conn-x', ['Retry-After' => ['99999']]);

        $deadline = RateLimiter::getRetryAfter('conn-x');
        $this->assertNotNull($deadline);
        $this->assertLessThanOrEqual(microtime(true) + 2.5, $deadline);
    }

    public function testRetryAfterZeroSkipsExponentialBackoff(): void
    {
        // With no Retry-After honored, backoff would sleep retryDelayMs (500ms+).
        Configuration::set('rateLimit.retryDelayMs', 500);

        RateLimiter::updateFromHeaders('conn-x', ['Retry-After' => ['0']]);

        $start = microtime(true);
        RateLimiter::waitForRetry('conn-x');
        $elapsed = microtime(true) - $start;

        $this->assertLessThan(0.4, $elapsed, 'Retry-After: 0 must mean "retry now", not exponential backoff');
        $this->assertNull(RateLimiter::getRetryAfter('conn-x'));
    }

    // ── fetchAll() termination guards ───────────────────────────────────

    public function testFetchAllStopsWhenServerRepeatsTheSamePage(): void
    {
        $pageJson = json_encode([
            ['id' => 'r1', 'name' => 'One'],
            ['id' => 'r2', 'name' => 'Two'],
        ]);

        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], $pageJson),
            new Response(200, [], $pageJson), // server ignores paging params
            new Response(200, [], $pageJson), // must never be requested
        ], $history);

        $collection = (new StubBareCollection($ninety))->fetchAll();

        $this->assertCount(2, $collection);
        $this->assertCount(2, $history, 'no-progress guard must stop after the first repeated page');
        $this->assertTrue($collection->hasFetchedAll());
    }

    public function testFetchAllHonorsMaxPagesCap(): void
    {
        $page = static fn (int $n): string => json_encode([
            ['id' => "p{$n}-a", 'name' => 'A'],
            ['id' => "p{$n}-b", 'name' => 'B'],
        ]);

        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], $page(1)),
            new Response(200, [], $page(2)),
            new Response(200, [], $page(3)), // beyond the cap — never requested
        ], $history);

        $collection = (new StubCappedCollection($ninety))->fetchAll();

        $this->assertCount(4, $collection);
        $this->assertCount(2, $history, 'MAX_FETCH_ALL_PAGES must hard-stop pagination');
    }

    public function testFetchAllOnGetCollectionMarksFetchedAll(): void
    {
        // A full-page-sized bare list previously left fetchedAll=false on
        // GET-style collections because fetchAll() early-returned fetch().
        $items = [];
        for ($i = 0; $i < 30; $i++) {
            $items[] = ['id' => "t{$i}", 'name' => "Team {$i}"];
        }

        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode($items)),
        ], $history);

        $collection = (new StubGetCollection($ninety))->fetchAll();

        $this->assertCount(30, $collection);
        $this->assertCount(1, $history);
        $this->assertTrue($collection->hasFetchedAll());
    }

    // ── teamMap unwrap edges ────────────────────────────────────────────

    public function testTeamMapPreservesEmptyTeamsAndSkipsNonArrayValues(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode([
                'team-1' => [['_id' => 'w1', 'title' => 'Rock 1']],
                'team-2' => [],       // team exists, zero rocks — must be preserved
                'team-3' => 'oops',   // hostile value — skipped, never fatal
            ])),
        ], $history);

        $collection = (new StubTeamMapCollection($ninety))->fetch();
        $grouped = $collection->groupedByTeam();

        $this->assertCount(1, $collection);
        $this->assertArrayHasKey('team-1', $grouped);
        $this->assertCount(1, $grouped['team-1']);
        $this->assertArrayHasKey('team-2', $grouped);
        $this->assertSame([], $grouped['team-2']);
        $this->assertArrayNotHasKey('team-3', $grouped);
    }

    // ── Pagination input clamps ─────────────────────────────────────────

    public function testInvalidPaginationInputsAreClamped(): void
    {
        // 1-based 'page' style: page floor 1, pageSize floor 1
        $bare = (new StubBareCollection('test-token-abc12'))->limit(0, -5);
        $body = $bare->buildQueryBody();
        $this->assertSame(1, $body['page']);
        $this->assertSame(1, $body['pageSize']);

        // 0-based 'pageIndex' style: pageIndex floor 0, pageSize floor 1
        $paginated = (new StubPaginatedCollection('test-token-abc12'))->limit(-3, 0);
        $body = $paginated->buildQueryBody();
        $this->assertSame(0, $body['pageIndex']);
        $this->assertSame(1, $body['pageSize']);
    }

    // ── Dirty tracking edges ────────────────────────────────────────────

    public function testIsDirtyResolvesPropertyAliases(): void
    {
        $issue = new Issue();
        $issue->hydrate(['id' => 'i1', 'intervalCode' => 'SHORT_TERM']);

        $this->assertFalse($issue->isDirty('interval'));

        $issue->set('interval', IntervalCode::LONG_TERM);

        $this->assertTrue($issue->isDirty('interval'));
        $this->assertTrue($issue->isDirty('intervalCode'));
    }

    public function testEqualValueDateTimeIsNotDirty(): void
    {
        $issue = new Issue();
        $issue->hydrate(['id' => 'i1', 'createdDate' => '2026-01-01T00:00:00.000Z']);

        // A NEW instance carrying the SAME instant must not read as dirty.
        $issue->set('createdDate', new \DateTimeImmutable('2026-01-01T00:00:00.000Z'));
        $this->assertFalse($issue->isDirty('createdDate'));

        $issue->set('createdDate', new \DateTimeImmutable('2026-06-30T00:00:00.000Z'));
        $this->assertTrue($issue->isDirty('createdDate'));
    }

    // ── Token-scoped cache invalidation ─────────────────────────────────

    public function testMutationInvalidatesOnlyItsOwnTokenScope(): void
    {
        $dir = $this->makeTempDir();
        Configuration::set('enabled.cache', true);
        Configuration::set('path.cache', $dir);

        try {
            $request = new RequestAbstraction(HttpMethod::GET, 'items/abc');
            $keyA = $request->makeCacheKey('token-aaaaa');
            $keyB = $request->makeCacheKey('token-bbbbb');

            $response = new RequestResponse(true, ['id' => 'abc'], [], 200, 'OK', 0.1, $request);
            Cache::store($keyA, $response);
            Cache::store($keyB, $response);

            ScrubCache::invalidate('items/abc', 'token-aaaaa');

            $this->assertNull(Cache::fetch($keyA), "the mutating token's cache entries must be cleared");
            $this->assertNotNull(Cache::fetch($keyB), "other tokens' cache entries must survive");
        } finally {
            $this->removeDir($dir);
        }
    }

    public function testCacheFetchRejectsForeignSerializedObjects(): void
    {
        $dir = $this->makeTempDir();
        Configuration::set('enabled.cache', true);
        Configuration::set('path.cache', $dir);

        try {
            $key = (new RequestAbstraction(HttpMethod::GET, 'items/abc'))->makeCacheKey('token-aaaaa');
            // Prime the singleton/cache dir, then tamper with the file.
            Cache::store($key, new RequestResponse(
                true, [], [], 200, 'OK', 0.1,
                new RequestAbstraction(HttpMethod::GET, 'items/abc')
            ));

            $file = $dir . DIRECTORY_SEPARATOR . 'ninetyapi-cache' . DIRECTORY_SEPARATOR . $key;
            $this->assertFileExists($file);
            file_put_contents($file, serialize(new \stdClass()));

            $this->assertNull(Cache::fetch($key), 'tampered cache payloads must not materialize');
        } finally {
            $this->removeDir($dir);
        }
    }

    public function testCacheKeyScopePrefixIsSeparableAndDeterministic(): void
    {
        $request = new RequestAbstraction(HttpMethod::GET, 'items/abc');

        $this->assertStringStartsWith(
            'ninetyapi-' . RequestAbstraction::scopePrefix('tok-1') . '-',
            $request->makeCacheKey('tok-1')
        );
        $this->assertStringStartsWith('ninetyapi-global-', $request->makeCacheKey());
        $this->assertSame(RequestAbstraction::scopePrefix('tok-1'), RequestAbstraction::scopePrefix('tok-1'));
        $this->assertNotSame(RequestAbstraction::scopePrefix('tok-1'), RequestAbstraction::scopePrefix('tok-2'));
    }
}
