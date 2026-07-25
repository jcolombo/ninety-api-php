<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as Psr7Request;
use GuzzleHttp\Psr7\Response;
use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Ninety;
use Jcolombo\NinetyApiPhp\Utility\HttpMethod;
use Jcolombo\NinetyApiPhp\Utility\RequestAbstraction;
use RuntimeException;

class NinetyConnectionTest extends TestCase
{
    // ---------------------------------------------------------------
    // Connection lifecycle
    // ---------------------------------------------------------------

    public function testConnectRequiresToken(): void
    {
        $this->expectException(RuntimeException::class);
        Ninety::connect('');
    }

    public function testConnectReturnsSameInstancePerToken(): void
    {
        $a = Ninety::connect('token-one-11111');
        $b = Ninety::connect('token-one-11111');
        $c = Ninety::connect('token-two-22222');

        $this->assertSame($a, $b);
        $this->assertNotSame($a, $c);
    }

    public function testDisconnectForgetsConnection(): void
    {
        $a = Ninety::connect('token-one-11111');
        Ninety::disconnect('token-one-11111');
        $b = Ninety::connect('token-one-11111');

        $this->assertNotSame($a, $b);
    }

    public function testDisconnectAllForgetsEveryConnection(): void
    {
        $a = Ninety::connect('token-one-11111');
        $b = Ninety::connect('token-two-22222');
        Ninety::disconnect();

        $this->assertNotSame($a, Ninety::connect('token-one-11111'));
        $this->assertNotSame($b, Ninety::connect('token-two-22222'));
    }

    public function testConnectionNameMasksToken(): void
    {
        $ninety = Ninety::connect('super-secret-token-xyz99');

        $this->assertStringEndsWith('xyz99', $ninety->connectionName());
        $this->assertStringNotContainsString('super-secret', $ninety->connectionName());
    }

    public function testConnectUsesConfiguredUrlByDefault(): void
    {
        $ninety = Ninety::connect('token-one-11111');
        $this->assertSame('https://api.public.ninety.io/v1/', $ninety->getUrl());
    }

    // ---------------------------------------------------------------
    // Request execution: auth, base URL
    // ---------------------------------------------------------------

    public function testExecuteSendsBearerAuthAndJsonHeaders(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection(
            [new Response(200, [], '[{"id":"t1","name":"Leadership"}]')],
            $history,
            'my-token-abc12'
        );

        $response = $ninety->execute(new RequestAbstraction(HttpMethod::GET, 'teams'));

        $this->assertTrue($response->success);
        $this->assertSame([['id' => 't1', 'name' => 'Leadership']], $response->body);
        $this->assertCount(1, $history);

        $sent = $history[0]['request'];
        $this->assertSame('GET', $sent->getMethod());
        $this->assertSame('https://api.public.ninety.io/v1/teams', (string) $sent->getUri());
        $this->assertSame('Bearer my-token-abc12', $sent->getHeaderLine('Authorization'));
        $this->assertSame('application/json', $sent->getHeaderLine('Accept'));
    }

    public function testExecuteHonorsCustomBaseUrl(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection(
            [new Response(200, [], '{"ok":true}')],
            $history,
            'token-one-11111',
            'https://example.test/api'
        );

        $ninety->execute(new RequestAbstraction(HttpMethod::GET, 'teams'));

        $this->assertSame('https://example.test/api/teams', (string) $history[0]['request']->getUri());
    }

    public function testExecuteAppendsQueryParameters(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(200, [], '{"ok":true}')], $history);

        $ninety->execute(new RequestAbstraction(HttpMethod::GET, 'teams', query: ['foo' => 'bar', 'n' => '2']));

        $this->assertSame('foo=bar&n=2', $history[0]['request']->getUri()->getQuery());
    }

    // ---------------------------------------------------------------
    // 429 retry behavior
    // ---------------------------------------------------------------

    public function testExecuteRetriesOn429AndSucceeds(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(429, ['Retry-After' => '0'], '{"message":"Too Many Requests"}'),
            new Response(200, [], '{"id":"abc123"}'),
        ], $history);

        $response = $ninety->execute(new RequestAbstraction(HttpMethod::GET, 'issues/abc123'));

        $this->assertTrue($response->success);
        $this->assertSame(200, $response->responseCode);
        $this->assertSame(['id' => 'abc123'], $response->body);
        $this->assertCount(2, $history);
    }

    public function testExecuteReturnsFailureWhenRetriesExhausted(): void
    {
        Configuration::set('rateLimit.maxRetries', 0);
        Configuration::set('error.enabled', false);

        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(429, ['Retry-After' => '0'], '{"message":"Too Many Requests"}'),
        ], $history);

        $response = $ninety->execute(new RequestAbstraction(HttpMethod::GET, 'issues/abc123'));

        $this->assertFalse($response->success);
        $this->assertSame(429, $response->responseCode);
        $this->assertCount(1, $history);
    }

    // ---------------------------------------------------------------
    // Error handling
    // ---------------------------------------------------------------

    public function testExecuteHandlesConnectException(): void
    {
        Configuration::set('error.enabled', false);

        $history = [];
        $ninety = $this->makeMockedConnection([
            new ConnectException('Connection refused', new Psr7Request('GET', 'teams')),
        ], $history);

        $response = $ninety->execute(new RequestAbstraction(HttpMethod::GET, 'teams'));

        $this->assertFalse($response->success);
        $this->assertSame(0, $response->responseCode);
        $this->assertNull($response->body);
        $this->assertStringContainsString('Connection refused', $response->responseReason);
    }

    public function testExecuteHandlesClientError(): void
    {
        Configuration::set('error.enabled', false);

        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(404, [], '{"statusCode":404,"message":"Issue not found","error":"Not Found"}'),
        ], $history);

        $response = $ninety->execute(new RequestAbstraction(HttpMethod::GET, 'issues/missing'));

        $this->assertFalse($response->success);
        $this->assertSame(404, $response->responseCode);
        $this->assertSame('Issue not found', $response->body['message']);
    }

    public function testExecuteHandlesServerError(): void
    {
        Configuration::set('error.enabled', false);

        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(500, [], '{"message":"boom"}'),
        ], $history);

        $response = $ninety->execute(new RequestAbstraction(HttpMethod::GET, 'teams'));

        $this->assertFalse($response->success);
        $this->assertSame(500, $response->responseCode);
        $this->assertSame(['message' => 'boom'], $response->body);
    }

    // ---------------------------------------------------------------
    // Body decoding edge cases
    // ---------------------------------------------------------------

    public function testExecuteHandles204EmptyBody(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(204, [], '')], $history);

        $response = $ninety->execute(new RequestAbstraction(HttpMethod::DELETE, 'todos/abc123'));

        $this->assertTrue($response->success);
        $this->assertSame(204, $response->responseCode);
        $this->assertNull($response->body);
    }

    public function testExecuteHandlesInvalidJsonWithoutThrowing(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(200, [], 'this is {not json')], $history);

        $response = $ninety->execute(new RequestAbstraction(HttpMethod::GET, 'teams'));

        $this->assertTrue($response->success);
        $this->assertNull($response->body);
    }

    public function testExecuteHandlesScalarJsonBodyWithoutThrowing(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(200, [], '"just a string"')], $history);

        $response = $ninety->execute(new RequestAbstraction(HttpMethod::GET, 'teams'));

        $this->assertTrue($response->success);
        $this->assertNull($response->body);
    }

    // ---------------------------------------------------------------
    // Cache integration
    // ---------------------------------------------------------------

    public function testGetResponsesAreCachedAndReplayed(): void
    {
        $dir = $this->makeTempDir();
        Configuration::set('enabled.cache', true);
        Configuration::set('path.cache', $dir);

        try {
            $history = [];
            $ninety = $this->makeMockedConnection([
                new Response(200, [], '[{"id":"t1","name":"A"}]'),
                new Response(200, [], '[{"id":"t2","name":"B"}]'),
            ], $history);

            $first = $ninety->execute(new RequestAbstraction(HttpMethod::GET, 'teams'));
            $second = $ninety->execute(new RequestAbstraction(HttpMethod::GET, 'teams'));

            $this->assertCount(1, $history);
            $this->assertNull($first->fromCacheKey);
            $this->assertNotNull($second->fromCacheKey);
            $this->assertSame($first->body, $second->body);
        } finally {
            $this->removeDir($dir);
        }
    }

    public function testMutationInvalidatesCache(): void
    {
        $dir = $this->makeTempDir();
        Configuration::set('enabled.cache', true);
        Configuration::set('path.cache', $dir);

        try {
            $history = [];
            $ninety = $this->makeMockedConnection([
                new Response(200, [], '[{"id":"t1"}]'),
                new Response(201, [], '{"id":"new1"}'),
                new Response(200, [], '[{"id":"t1"},{"id":"t2"}]'),
            ], $history);

            $ninety->execute(new RequestAbstraction(HttpMethod::GET, 'teams'));
            $ninety->execute(new RequestAbstraction(HttpMethod::POST, 'issues', data: ['title' => 'X', 'teamId' => 't1']));
            $refetched = $ninety->execute(new RequestAbstraction(HttpMethod::GET, 'teams'));

            $this->assertCount(3, $history);
            $this->assertNull($refetched->fromCacheKey);
            $this->assertCount(2, $refetched->body);
        } finally {
            $this->removeDir($dir);
        }
    }

    public function testQueryPostsAreNotCachedByDefault(): void
    {
        $dir = $this->makeTempDir();
        Configuration::set('enabled.cache', true);
        Configuration::set('path.cache', $dir);

        try {
            $history = [];
            $ninety = $this->makeMockedConnection([
                new Response(200, [], '{"items":[],"totalCount":0}'),
                new Response(200, [], '{"items":[],"totalCount":0}'),
            ], $history);

            $ninety->execute(new RequestAbstraction(HttpMethod::POST, 'issues/query', body: ['pageIndex' => 0]));
            $second = $ninety->execute(new RequestAbstraction(HttpMethod::POST, 'issues/query', body: ['pageIndex' => 0]));

            $this->assertCount(2, $history);
            $this->assertNull($second->fromCacheKey);
        } finally {
            $this->removeDir($dir);
        }
    }

    // ---------------------------------------------------------------
    // Raw escape hatches
    // ---------------------------------------------------------------

    public function testGetEscapeHatchReturnsDecodedBody(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(200, [], '[{"id":"t1"}]')], $history);

        $teams = $ninety->get('teams', ['x' => '1']);

        $this->assertSame([['id' => 't1']], $teams);
        $this->assertSame('x=1', $history[0]['request']->getUri()->getQuery());
    }

    public function testPostEscapeHatchSendsJsonBody(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(201, [], '{"id":"new1","title":"T"}')], $history);

        $created = $ninety->post('todos', ['title' => 'T']);

        $this->assertSame(['id' => 'new1', 'title' => 'T'], $created);
        $sent = $history[0]['request'];
        $this->assertSame('POST', $sent->getMethod());
        $this->assertSame(['title' => 'T'], json_decode((string) $sent->getBody(), true));
    }

    public function testPatchEscapeHatchUsesPatchVerb(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(200, [], '{"id":"a1","title":"New"}')], $history);

        $updated = $ninety->patch('issues/a1', ['title' => 'New']);

        $this->assertSame('PATCH', $history[0]['request']->getMethod());
        $this->assertSame(['id' => 'a1', 'title' => 'New'], $updated);
    }

    public function testDeleteEscapeHatchReturnsNullOn204(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(204, [], '')], $history);

        $this->assertNull($ninety->delete('todos/a1'));
        $this->assertSame('DELETE', $history[0]['request']->getMethod());
    }

    public function testRequestEscapeHatchAcceptsStringMethodAndRoutesQueryPosts(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(200, [], '{"items":[]}')], $history);

        $response = $ninety->request('post', '/issues/query/', ['pageIndex' => 0]);

        $this->assertTrue($response->request->isQueryPost());
        $this->assertFalse($response->request->isMutation());
        $this->assertSame('https://api.public.ninety.io/v1/issues/query', (string) $history[0]['request']->getUri());
    }

    // ---------------------------------------------------------------
    // Resource facades
    // ---------------------------------------------------------------

    public function testFacadeMethodsResolveBuiltEntitiesThroughClassMap(): void
    {
        $ninety = Ninety::connect('token-one-11111');

        $expected = [
            'issues' => \Jcolombo\NinetyApiPhp\Entity\Collection\IssueCollection::class,
            'todos' => \Jcolombo\NinetyApiPhp\Entity\Collection\TodoCollection::class,
            'rocks' => \Jcolombo\NinetyApiPhp\Entity\Collection\RockCollection::class,
            'milestones' => \Jcolombo\NinetyApiPhp\Entity\Resource\Milestone::class,
            'kpis' => \Jcolombo\NinetyApiPhp\Entity\Collection\KpiCollection::class,
            'teams' => \Jcolombo\NinetyApiPhp\Entity\Collection\TeamCollection::class,
            'users' => \Jcolombo\NinetyApiPhp\Entity\Resource\User::class,
        ];
        foreach ($expected as $method => $class) {
            $entity = $ninety->{$method}();
            $this->assertInstanceOf($class, $entity);
            $this->assertSame($ninety, $entity->getConnection());
        }
    }

    public function testFacadeThrowsOnUnknownClassMapEntry(): void
    {
        Configuration::set('classMap.entity', []);
        $ninety = Ninety::connect('token-one-11111');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/No classMap entry/');
        $ninety->issues();
    }
}
