<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use Jcolombo\NinetyApiPhp\Request;
use Jcolombo\NinetyApiPhp\Utility\HttpMethod;

class RequestTest extends TestCase
{
    public function testFetchBuildsGetWithId(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(200, [], '{"id":"abc123","title":"Fix it"}')], $history);

        $response = Request::fetch($ninety, 'issues', 'abc123');

        $this->assertTrue($response->success);
        $this->assertSame('Fix it', $response->body['title']);
        $sent = $history[0]['request'];
        $this->assertSame('GET', $sent->getMethod());
        $this->assertSame('https://api.public.ninety.io/v1/issues/abc123', (string) $sent->getUri());
        $this->assertSame('', (string) $sent->getBody());
    }

    public function testFetchAppendsQueryParameters(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(200, [], '{"id":"u1"}')], $history);

        Request::fetch($ninety, 'users', 'u1', ['expand' => 'teams']);

        $this->assertSame('expand=teams', $history[0]['request']->getUri()->getQuery());
    }

    public function testQueryPostsBodyToQueryEndpoint(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection(
            [new Response(200, [], '{"items":[{"id":"i1"}],"totalCount":1}')],
            $history
        );

        $dto = ['pageIndex' => 0, 'pageSize' => 25, 'teamId' => 't1'];
        $response = Request::query($ninety, 'issues', $dto);

        $this->assertTrue($response->success);
        $this->assertSame(1, $response->body['totalCount']);
        $this->assertTrue($response->request->isQueryPost());
        $this->assertFalse($response->request->isMutation());

        $sent = $history[0]['request'];
        $this->assertSame('POST', $sent->getMethod());
        $this->assertSame('https://api.public.ninety.io/v1/issues/query', (string) $sent->getUri());
        $this->assertSame($dto, json_decode((string) $sent->getBody(), true));
    }

    public function testQuerySupportsNestedResourcePaths(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(200, [], '{"items":[]}')], $history);

        Request::query($ninety, 'scorecard/kpis', ['pageIndex' => 0]);

        $this->assertSame(
            'https://api.public.ninety.io/v1/scorecard/kpis/query',
            (string) $history[0]['request']->getUri()
        );
    }

    public function testCreatePostsMutationData(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(201, [], '{"id":"new1","title":"T"}')], $history);

        $data = ['title' => 'T', 'teamId' => 't1'];
        $response = Request::create($ninety, 'issues', $data);

        $this->assertTrue($response->success);
        $this->assertSame(201, $response->responseCode);
        $this->assertTrue($response->request->isMutation());
        $this->assertFalse($response->request->isQueryPost());

        $sent = $history[0]['request'];
        $this->assertSame('POST', $sent->getMethod());
        $this->assertSame('https://api.public.ninety.io/v1/issues', (string) $sent->getUri());
        $this->assertSame($data, json_decode((string) $sent->getBody(), true));
    }

    public function testUpdateUsesPatchVerb(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(200, [], '{"_id":"r1","title":"New"}')], $history);

        $response = Request::update($ninety, 'rocks', 'r1', ['title' => 'New']);

        $this->assertTrue($response->success);
        $this->assertTrue($response->request->isMutation());

        $sent = $history[0]['request'];
        $this->assertSame('PATCH', $sent->getMethod());
        $this->assertSame('https://api.public.ninety.io/v1/rocks/r1', (string) $sent->getUri());
        $this->assertSame(['title' => 'New'], json_decode((string) $sent->getBody(), true));
    }

    public function testDeleteHandles204EmptyBody(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(204, [], '')], $history);

        $response = Request::delete($ninety, 'todos', 'td1');

        $this->assertTrue($response->success);
        $this->assertSame(204, $response->responseCode);
        $this->assertNull($response->body);
        $this->assertSame('DELETE', $history[0]['request']->getMethod());
        $this->assertSame('https://api.public.ninety.io/v1/todos/td1', (string) $history[0]['request']->getUri());
    }

    public function testDeletePassesThroughEntityBody(): void
    {
        // Rocks delete returns 200 + the deleted entity (not 204)
        $history = [];
        $ninety = $this->makeMockedConnection(
            [new Response(200, [], '{"_id":"r1","title":"Killed rock"}')],
            $history
        );

        $response = Request::delete($ninety, 'rocks', 'r1');

        $this->assertTrue($response->success);
        $this->assertSame(200, $response->responseCode);
        $this->assertSame('Killed rock', $response->body['title']);
    }

    public function testCustomAutoDetectsQueryPostPaths(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(200, [], '[]')], $history);

        $response = Request::custom($ninety, HttpMethod::POST, 'todos/query', ['page' => 1]);

        $this->assertTrue($response->request->isQueryPost());
        $this->assertFalse($response->request->isMutation());
        $this->assertSame(['page' => 1], json_decode((string) $history[0]['request']->getBody(), true));
    }

    public function testCustomTreatsSubResourcePostAsMutation(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection(
            [new Response(200, [], '{"id":"s1","value":42}')],
            $history
        );

        $payload = ['value' => 42, 'periodStartDate' => '2026-07-20'];
        $response = Request::custom($ninety, HttpMethod::POST, 'scorecard/kpis/k1/scores', $payload);

        $this->assertTrue($response->request->isMutation());
        $this->assertFalse($response->request->isQueryPost());
        $this->assertSame(
            'https://api.public.ninety.io/v1/scorecard/kpis/k1/scores',
            (string) $history[0]['request']->getUri()
        );
        $this->assertSame($payload, json_decode((string) $history[0]['request']->getBody(), true));
    }

    public function testCustomHonorsExplicitQueryPostFlag(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(200, [], '{"items":[]}')], $history);

        // Path lacks the /query suffix, but caller forces query-post semantics
        $response = Request::custom($ninety, HttpMethod::POST, 'issues/search', ['q' => 'x'], [], true);

        $this->assertTrue($response->request->isQueryPost());
        $this->assertFalse($response->request->isMutation());
    }

    public function testCustomAcceptsStringMethod(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(204, [], '')], $history);

        $response = Request::custom($ninety, 'delete', 'scorecard/kpis/k1/scores/2026-07-20');

        $this->assertTrue($response->success);
        $this->assertSame('DELETE', $history[0]['request']->getMethod());
        $this->assertSame(
            'https://api.public.ninety.io/v1/scorecard/kpis/k1/scores/2026-07-20',
            (string) $history[0]['request']->getUri()
        );
    }

    public function testPathsAreNormalizedAgainstStraySlashes(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(200, [], '{"id":"a1"}')], $history);

        Request::fetch($ninety, '/issues/', 'a1');

        $this->assertSame('https://api.public.ninety.io/v1/issues/a1', (string) $history[0]['request']->getUri());
    }
}
