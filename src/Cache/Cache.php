<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Cache;

use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Utility\RequestResponse;

/**
 * File-based response cache.
 *
 * Enabled when `enabled.cache` is true AND a writable base directory is
 * available — from the `path.cache` config value or the optional
 * NINETYAPI_REQUEST_CACHE_PATH constant (config wins). Lifespan comes from
 * `cache.lifespan` (seconds, default 300). Host apps may swap the backend
 * entirely via {@see registerCacheMethods()}.
 */
class Cache
{
    private static ?self $instance = null;

    private bool $enabled;

    private ?string $cachePath;

    private int $lifespan;

    /** @var ?callable */
    private $customRead = null;

    /** @var ?callable */
    private $customWrite = null;

    /** @var ?callable */
    private $customClear = null;

    private function __construct()
    {
        $basePath = Configuration::get('path.cache');
        if (!is_string($basePath) || $basePath === '') {
            $basePath = defined('NINETYAPI_REQUEST_CACHE_PATH')
                ? constant('NINETYAPI_REQUEST_CACHE_PATH')
                : null;
        }

        $this->enabled = Configuration::get('enabled.cache') === true
            && is_string($basePath)
            && $basePath !== '';
        $this->cachePath = is_string($basePath) && $basePath !== ''
            ? rtrim($basePath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'ninetyapi-cache' . DIRECTORY_SEPARATOR
            : null;
        $this->lifespan = (int) Configuration::get('cache.lifespan', 300);
    }

    public static function fetch(string $key): ?RequestResponse
    {
        $self = self::getInstance();
        if (!$self->enabled) {
            return null;
        }

        if ($self->customRead !== null) {
            return ($self->customRead)($key);
        }

        $file = $self->cachePath . $key;
        if (!file_exists($file)) {
            return null;
        }

        // DST-aware validity: use time() - filemtime() to avoid DST transition bugs
        if (time() - filemtime($file) >= $self->lifespan) {
            @unlink($file);
            return null;
        }

        $contents = file_get_contents($file);
        if ($contents === false) {
            return null;
        }

        // allowed_classes hardens against object injection from a tampered
        // cache dir — only the SDK's own response graph may materialize.
        $response = @unserialize($contents, ['allowed_classes' => [
            RequestResponse::class,
            \Jcolombo\NinetyApiPhp\Utility\RequestAbstraction::class,
            \Jcolombo\NinetyApiPhp\Utility\HttpMethod::class,
        ]]);
        return $response instanceof RequestResponse ? $response : null;
    }

    public static function store(string $key, RequestResponse $response): void
    {
        $self = self::getInstance();
        if (!$self->enabled) {
            return;
        }

        if ($self->customWrite !== null) {
            ($self->customWrite)($key, $response);
            return;
        }

        if (!is_dir($self->cachePath)) {
            mkdir($self->cachePath, 0755, true);
        }

        file_put_contents($self->cachePath . $key, serialize($response));
    }

    public static function clear(?string $key = null): void
    {
        $self = self::getInstance();
        if (!$self->enabled) {
            return;
        }

        if ($self->customClear !== null) {
            ($self->customClear)($key);
            return;
        }

        if ($key !== null) {
            $file = $self->cachePath . $key;
            if (file_exists($file)) {
                @unlink($file);
            }
            return;
        }

        // Clear all cache files
        if ($self->cachePath !== null && is_dir($self->cachePath)) {
            $files = glob($self->cachePath . '*');
            if ($files !== false) {
                foreach ($files as $file) {
                    if (is_file($file)) {
                        @unlink($file);
                    }
                }
            }
        }
    }

    /**
     * Clear only the cache entries belonging to one connection scope — file
     * keys carry a `ninetyapi-<scope>-` prefix, so a mutation on token A
     * never wipes token B's cached reads. Custom backends receive their
     * clear callable with the prefix (`ninetyapi-<scope>-`) as the key
     * argument and may interpret it as a prefix wildcard; backends that
     * cannot should treat it as a full clear.
     */
    public static function clearScope(string $scopePrefix): void
    {
        $self = self::getInstance();
        if (!$self->enabled) {
            return;
        }

        $prefix = 'ninetyapi-' . $scopePrefix . '-';

        if ($self->customClear !== null) {
            ($self->customClear)($prefix);
            return;
        }

        if ($self->cachePath !== null && is_dir($self->cachePath)) {
            $files = glob($self->cachePath . $prefix . '*');
            if ($files !== false) {
                foreach ($files as $file) {
                    if (is_file($file)) {
                        @unlink($file);
                    }
                }
            }
        }
    }

    public static function registerCacheMethods(callable $read, callable $write, callable $clear): void
    {
        $self = self::getInstance();
        $self->customRead = $read;
        $self->customWrite = $write;
        $self->customClear = $clear;
    }

    public static function isEnabled(): bool
    {
        return self::getInstance()->enabled;
    }

    public static function reset(): void
    {
        self::$instance = null;
    }

    private static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
}
