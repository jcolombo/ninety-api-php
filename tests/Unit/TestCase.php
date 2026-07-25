<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Jcolombo\NinetyApiPhp\Cache\Cache;
use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Ninety;
use Jcolombo\NinetyApiPhp\Utility\Log;
use Jcolombo\NinetyApiPhp\Utility\RateLimiter;

/**
 * Base test case: resets all package singletons around every test so config
 * mutations never leak between tests.
 */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetSingletons();
    }

    protected function tearDown(): void
    {
        $this->resetSingletons();
        parent::tearDown();
    }

    protected function resetSingletons(): void
    {
        Configuration::reset();
        Cache::reset();
        Log::reset();
        RateLimiter::reset();
        Ninety::disconnect();
    }

    /**
     * Create a connection wired to a Guzzle MockHandler. Requests made through
     * the connection are recorded into $history (Guzzle history middleware
     * entries: ['request' => …, 'response' => …]).
     *
     * Rate-limiter delays are zeroed so tests stay fast.
     *
     * @param array $queue   Responses/exceptions for the MockHandler queue
     * @param array $history Captured transaction history (by reference)
     */
    protected function makeMockedConnection(
        array $queue,
        array &$history,
        string $token = 'test-token-abc12',
        ?string $url = null
    ): Ninety {
        Configuration::set('rateLimit.minDelayMs', 0);
        Configuration::set('rateLimit.retryDelayMs', 1);

        $stack = HandlerStack::create(new MockHandler($queue));
        $stack->push(Middleware::history($history));

        $ninety = Ninety::connect($token, $url);
        $ninety->setHandler($stack);

        return $ninety;
    }

    /**
     * Create a unique writable temp directory. Callers are responsible for
     * cleanup via {@see removeDir()}.
     */
    protected function makeTempDir(string $prefix = 'ninetyapi-test-'): string
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid($prefix, true);
        mkdir($dir, 0755, true);
        return $dir;
    }

    protected function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
