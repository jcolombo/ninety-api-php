<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use Jcolombo\NinetyApiPhp\Configuration;

class ConfigurationTest extends TestCase
{
    public function testDefaultsLoadFromPackagedJson(): void
    {
        $this->assertSame('https://api.public.ninety.io/v1/', Configuration::get('connection.url'));
        $this->assertSame(30, Configuration::get('connection.timeout'));
        $this->assertTrue(Configuration::get('connection.verify'));
        $this->assertFalse(Configuration::get('enabled.cache'));
        $this->assertFalse(Configuration::get('enabled.logging'));
        $this->assertFalse(Configuration::get('devMode'));
    }

    public function testDefaultsIncludeFullConfigShape(): void
    {
        // Every top-level block required by the spec must exist in defaults.
        foreach (['connection', 'path', 'enabled', 'cache', 'rateLimit', 'log', 'devMode', 'testing', 'error', 'classMap'] as $key) {
            $this->assertTrue(Configuration::has($key), "Missing top-level config block: {$key}");
        }
    }

    public function testRateLimitDefaults(): void
    {
        $this->assertTrue(Configuration::get('rateLimit.enabled'));
        // Ninety documents 25 req/s per user (Thrive plan); defaults stay under it.
        $this->assertSame(50, Configuration::get('rateLimit.minDelayMs'));
        $this->assertSame(1, Configuration::get('rateLimit.safetyBuffer'));
        $this->assertSame(3, Configuration::get('rateLimit.maxRetries'));
        $this->assertSame(2000, Configuration::get('rateLimit.retryDelayMs'));
        $this->assertSame(1200, Configuration::get('rateLimit.perMinute'));
        $this->assertSame(30000, Configuration::get('rateLimit.perHour'));
    }

    public function testCacheDefaults(): void
    {
        $this->assertSame(300, Configuration::get('cache.lifespan'));
        $this->assertFalse(Configuration::get('cache.queryPosts'));
    }

    public function testClassMapDefaults(): void
    {
        $this->assertSame(
            'Jcolombo\\NinetyApiPhp\\Entity\\Collection\\EntityCollection',
            Configuration::get('classMap.defaultCollection')
        );
        // All 7 API domains represented.
        foreach (['issue', 'todo', 'rock', 'milestone', 'kpi', 'team', 'user', 'score', 'note'] as $entity) {
            $this->assertSame('resource', Configuration::get("classMap.entity.{$entity}.type"), "classMap missing entity: {$entity}");
        }
        foreach (['issues', 'todos', 'rocks', 'kpis', 'teams'] as $collection) {
            $this->assertSame('collection', Configuration::get("classMap.entity.{$collection}.type"), "classMap missing collection: {$collection}");
        }
        // No list endpoints exist for these — they must not map to collections.
        $this->assertNull(Configuration::get('classMap.entity.milestone.collectionKey'));
        $this->assertNull(Configuration::get('classMap.entity.user.collectionKey'));
    }

    public function testSetAndGet(): void
    {
        Configuration::set('connection.timeout', 5);
        $this->assertSame(5, Configuration::get('connection.timeout'));
    }

    public function testGetReturnsDefaultForMissingKey(): void
    {
        $this->assertSame('fallback', Configuration::get('nope.not.there', 'fallback'));
        $this->assertNull(Configuration::get('nope.not.there'));
    }

    public function testLoadMergesOverridesRecursively(): void
    {
        $dir = $this->makeTempDir();
        $file = $dir . DIRECTORY_SEPARATOR . 'override.json';
        file_put_contents($file, json_encode([
            'connection' => ['timeout' => 99],
            'custom' => ['flag' => true],
        ]));

        Configuration::load($file);

        $this->assertSame(99, Configuration::get('connection.timeout'));
        // Untouched sibling keys survive the merge.
        $this->assertSame('https://api.public.ninety.io/v1/', Configuration::get('connection.url'));
        $this->assertTrue(Configuration::get('custom.flag'));

        $this->removeDir($dir);
    }

    public function testOverloadResolvesDirectoryToConventionFile(): void
    {
        $dir = $this->makeTempDir();
        file_put_contents(
            $dir . DIRECTORY_SEPARATOR . 'ninetyapi.config.json',
            json_encode(['devMode' => true])
        );

        Configuration::overload($dir);
        $this->assertTrue(Configuration::get('devMode'));

        $this->removeDir($dir);
    }

    public function testOverloadIgnoresMissingFile(): void
    {
        $dir = $this->makeTempDir();
        Configuration::overload($dir); // no ninetyapi.config.json inside
        $this->assertFalse(Configuration::get('devMode'));
        $this->removeDir($dir);
    }

    public function testResetRestoresDefaults(): void
    {
        Configuration::set('devMode', true);
        Configuration::reset();
        $this->assertFalse(Configuration::get('devMode'));
    }
}
