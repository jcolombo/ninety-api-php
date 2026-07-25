<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use Jcolombo\NinetyApiPhp\Cache\Cache;
use Jcolombo\NinetyApiPhp\Cache\ScrubCache;
use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Utility\HttpMethod;
use Jcolombo\NinetyApiPhp\Utility\RequestAbstraction;
use Jcolombo\NinetyApiPhp\Utility\RequestResponse;

class CacheTest extends TestCase
{
    private ?string $tempDir = null;

    protected function tearDown(): void
    {
        if ($this->tempDir !== null) {
            $this->removeDir($this->tempDir);
            $this->tempDir = null;
        }
        parent::tearDown();
    }

    private function enableCache(int $lifespan = 300): void
    {
        $this->tempDir = $this->makeTempDir();
        Configuration::set('enabled.cache', true);
        Configuration::set('path.cache', $this->tempDir);
        Configuration::set('cache.lifespan', $lifespan);
        Cache::reset(); // re-read config
    }

    private function makeResponse(string $url = 'teams'): RequestResponse
    {
        return new RequestResponse(
            success: true,
            body: [['id' => 'abc', 'name' => 'Leadership']],
            headers: [],
            responseCode: 200,
            responseReason: 'OK',
            responseTime: 0.05,
            request: new RequestAbstraction(HttpMethod::GET, $url),
        );
    }

    public function testDisabledByDefault(): void
    {
        $this->assertFalse(Cache::isEnabled());
        $this->assertNull(Cache::fetch('ninetyapi-anything'));
    }

    public function testDisabledWithoutPathEvenWhenFlagOn(): void
    {
        if (defined('NINETYAPI_REQUEST_CACHE_PATH')) {
            $this->markTestSkipped('Constant fallback already defined in this process.');
        }
        Configuration::set('enabled.cache', true); // no path.cache set
        Cache::reset();
        $this->assertFalse(Cache::isEnabled());
    }

    public function testStoreAndFetchRoundTrip(): void
    {
        $this->enableCache();
        $response = $this->makeResponse();
        $key = $response->request->makeCacheKey();

        Cache::store($key, $response);
        $cached = Cache::fetch($key);

        $this->assertInstanceOf(RequestResponse::class, $cached);
        $this->assertSame($response->body, $cached->body);
        $this->assertSame('teams', $cached->request->resourceUrl);
    }

    public function testFetchMissReturnsNull(): void
    {
        $this->enableCache();
        $this->assertNull(Cache::fetch('ninetyapi-missing'));
    }

    public function testExpiredEntryEvicted(): void
    {
        $this->enableCache(lifespan: 0); // everything expires immediately
        $response = $this->makeResponse();
        $key = $response->request->makeCacheKey();

        Cache::store($key, $response);
        $this->assertNull(Cache::fetch($key));
        $this->assertFileDoesNotExist(
            $this->tempDir . DIRECTORY_SEPARATOR . 'ninetyapi-cache' . DIRECTORY_SEPARATOR . $key,
            'Expired file should be unlinked on fetch'
        );
    }

    public function testClearSpecificKey(): void
    {
        $this->enableCache();
        $a = $this->makeResponse('teams');
        $b = $this->makeResponse('users/abc');

        Cache::store($a->request->makeCacheKey(), $a);
        Cache::store($b->request->makeCacheKey(), $b);
        Cache::clear($a->request->makeCacheKey());

        $this->assertNull(Cache::fetch($a->request->makeCacheKey()));
        $this->assertNotNull(Cache::fetch($b->request->makeCacheKey()));
    }

    public function testClearAll(): void
    {
        $this->enableCache();
        $a = $this->makeResponse('teams');
        $b = $this->makeResponse('users/abc');

        Cache::store($a->request->makeCacheKey(), $a);
        Cache::store($b->request->makeCacheKey(), $b);
        Cache::clear();

        $this->assertNull(Cache::fetch($a->request->makeCacheKey()));
        $this->assertNull(Cache::fetch($b->request->makeCacheKey()));
    }

    public function testScrubCacheInvalidateClearsAll(): void
    {
        $this->enableCache();
        $response = $this->makeResponse();
        $key = $response->request->makeCacheKey();
        Cache::store($key, $response);

        ScrubCache::invalidate('issues/abc123');

        $this->assertNull(Cache::fetch($key));
    }

    public function testScrubCacheNoopWhenDisabled(): void
    {
        // Must not blow up with cache disabled / no path.
        ScrubCache::invalidate('issues/abc123');
        $this->assertFalse(Cache::isEnabled());
    }

    public function testCorruptCacheFileReturnsNull(): void
    {
        $this->enableCache();
        $dir = $this->tempDir . DIRECTORY_SEPARATOR . 'ninetyapi-cache';
        mkdir($dir, 0755, true);
        file_put_contents($dir . DIRECTORY_SEPARATOR . 'ninetyapi-corrupt', 'not-serialized-data');

        $this->assertNull(Cache::fetch('ninetyapi-corrupt'));
    }

    public function testCustomBackendRegistration(): void
    {
        $this->enableCache();
        $store = [];

        Cache::registerCacheMethods(
            read: function (string $key) use (&$store) { return $store[$key] ?? null; },
            write: function (string $key, RequestResponse $response) use (&$store) { $store[$key] = $response; },
            clear: function (?string $key) use (&$store) {
                if ($key === null) {
                    $store = [];
                } else {
                    unset($store[$key]);
                }
            },
        );

        $response = $this->makeResponse();
        $key = $response->request->makeCacheKey();

        Cache::store($key, $response);
        $this->assertArrayHasKey($key, $store, 'Custom write used');
        $this->assertSame($response, Cache::fetch($key), 'Custom read used');

        Cache::clear($key);
        $this->assertArrayNotHasKey($key, $store, 'Custom clear used');
    }

    public function testConstantFallbackPathEnablesCache(): void
    {
        // NINETYAPI_REQUEST_CACHE_PATH acts as fallback when path.cache is null.
        // Constants can't be undefined per-test, so only run this when it's
        // either already defined (prior run) or definable fresh.
        $this->tempDir = $this->makeTempDir();
        if (!defined('NINETYAPI_REQUEST_CACHE_PATH')) {
            define('NINETYAPI_REQUEST_CACHE_PATH', $this->tempDir);
        }
        Configuration::set('enabled.cache', true);
        Cache::reset();

        $this->assertTrue(Cache::isEnabled());
    }
}
