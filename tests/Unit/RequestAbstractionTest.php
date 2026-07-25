<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Utility\HttpMethod;
use Jcolombo\NinetyApiPhp\Utility\RequestAbstraction;

class RequestAbstractionTest extends TestCase
{
    public function testHttpMethodIncludesPatch(): void
    {
        $this->assertSame('PATCH', HttpMethod::PATCH->value);
        $this->assertCount(5, HttpMethod::cases());
    }

    public function testCacheKeyIsDeterministic(): void
    {
        $a = new RequestAbstraction(HttpMethod::GET, 'issues/abc', query: ['x' => 1]);
        $b = new RequestAbstraction(HttpMethod::GET, 'issues/abc', query: ['x' => 1]);
        $this->assertSame($a->makeCacheKey(), $b->makeCacheKey());
        $this->assertStringStartsWith('ninetyapi-', $a->makeCacheKey());
    }

    public function testCacheKeyVariesByMethodUrlQueryAndBody(): void
    {
        $base = new RequestAbstraction(HttpMethod::GET, 'issues/abc');
        $differentUrl = new RequestAbstraction(HttpMethod::GET, 'issues/def');
        $differentMethod = new RequestAbstraction(HttpMethod::POST, 'issues/abc');
        $differentQuery = new RequestAbstraction(HttpMethod::GET, 'issues/abc', query: ['a' => 1]);
        $withBody = new RequestAbstraction(HttpMethod::POST, 'issues/abc', body: ['teamId' => 't1']);
        $otherBody = new RequestAbstraction(HttpMethod::POST, 'issues/abc', body: ['teamId' => 't2']);

        $keys = [
            $base->makeCacheKey(),
            $differentUrl->makeCacheKey(),
            $differentMethod->makeCacheKey(),
            $differentQuery->makeCacheKey(),
            $withBody->makeCacheKey(),
            $otherBody->makeCacheKey(),
        ];
        $this->assertSame($keys, array_values(array_unique($keys)), 'Cache keys must all differ');
    }

    public function testMutationDataDoesNotAffectCacheKey(): void
    {
        // Mutations are never cached; the key covers only read identity.
        $a = new RequestAbstraction(HttpMethod::POST, 'issues', data: ['title' => 'A']);
        $b = new RequestAbstraction(HttpMethod::POST, 'issues', data: ['title' => 'B']);
        $this->assertSame($a->makeCacheKey(), $b->makeCacheKey());
    }

    public function testIsQueryPost(): void
    {
        $queryPost = new RequestAbstraction(HttpMethod::POST, 'issues/query', body: ['pageSize' => 20]);
        $createPost = new RequestAbstraction(HttpMethod::POST, 'issues', data: ['title' => 'x']);
        $get = new RequestAbstraction(HttpMethod::GET, 'issues/abc');

        $this->assertTrue($queryPost->isQueryPost());
        $this->assertFalse($createPost->isQueryPost());
        $this->assertFalse($get->isQueryPost());
    }

    public function testIsCacheableGetAlways(): void
    {
        $get = new RequestAbstraction(HttpMethod::GET, 'teams');
        $this->assertTrue($get->isCacheable());
    }

    public function testQueryPostCacheableOnlyWithFlag(): void
    {
        $queryPost = new RequestAbstraction(HttpMethod::POST, 'todos/query', body: []);

        $this->assertFalse($queryPost->isCacheable(), 'queryPosts flag defaults off');

        Configuration::set('cache.queryPosts', true);
        $this->assertTrue($queryPost->isCacheable());
    }

    public function testMutationsNeverCacheable(): void
    {
        foreach ([
            new RequestAbstraction(HttpMethod::POST, 'issues', data: ['title' => 'x']),
            new RequestAbstraction(HttpMethod::PATCH, 'issues/abc', data: ['title' => 'y']),
            new RequestAbstraction(HttpMethod::DELETE, 'issues/abc'),
            new RequestAbstraction(HttpMethod::PUT, 'anything'),
        ] as $request) {
            $this->assertFalse($request->isCacheable(), "{$request->method->value} must not be cacheable");
            $this->assertTrue($request->isMutation(), "{$request->method->value} must be a mutation");
        }
    }

    public function testReadsAreNotMutations(): void
    {
        $get = new RequestAbstraction(HttpMethod::GET, 'teams');
        $queryPost = new RequestAbstraction(HttpMethod::POST, 'rocks/query', body: ['pageIndex' => 0]);

        $this->assertFalse($get->isMutation());
        $this->assertFalse($queryPost->isMutation());
    }
}
