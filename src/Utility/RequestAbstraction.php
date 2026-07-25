<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Utility;

use Jcolombo\NinetyApiPhp\Configuration;

/**
 * Immutable description of a single API request.
 *
 * Ninety splits read filtering into POST /…/query endpoints that take a JSON
 * query DTO. That payload lives in {@see $body} (distinct from {@see $data},
 * the payload of a mutation) so caching logic can treat POST-queries as reads.
 */
class RequestAbstraction
{
    /**
     * @param HttpMethod           $method      HTTP verb
     * @param string               $resourceUrl Path relative to the API base (e.g. "issues/abc123")
     * @param array<string, mixed>|null $data   Mutation payload (create/update JSON body)
     * @param array<string, mixed>|null $body   POST-query DTO payload (read-via-POST JSON body)
     * @param array<string, mixed> $query       URL query-string parameters
     */
    public function __construct(
        public readonly HttpMethod $method,
        public readonly string $resourceUrl,
        public readonly ?array $data = null,
        public readonly ?array $body = null,
        public readonly array $query = [],
    ) {}

    /**
     * True when this is a read-via-POST query request (POST with a query DTO body).
     */
    public function isQueryPost(): bool
    {
        return $this->method === HttpMethod::POST && $this->body !== null;
    }

    /**
     * True when a resource path points at one of Ninety's read-via-POST query
     * endpoints (e.g. "issues/query", "scorecard/kpis/query").
     */
    public static function isQueryPath(string $path): bool
    {
        $path = trim($path, '/');
        return $path === 'query' || str_ends_with($path, '/query');
    }

    /**
     * True when the response of this request may be cached.
     *
     * GET requests are always cacheable. POST-query requests are cacheable
     * only when the `cache.queryPosts` config flag is enabled (default off).
     */
    public function isCacheable(): bool
    {
        if ($this->method === HttpMethod::GET) {
            return true;
        }
        if ($this->isQueryPost()) {
            return (bool) Configuration::get('cache.queryPosts', false);
        }
        return false;
    }

    /**
     * True when this request mutates server state (and must invalidate cache).
     */
    public function isMutation(): bool
    {
        return match ($this->method) {
            HttpMethod::GET => false,
            HttpMethod::POST => !$this->isQueryPost(),
            default => true,
        };
    }

    /**
     * Deterministic cache key covering method, URL, query params, and the
     * POST-query body (so differing query DTOs never collide).
     *
     * Pass a $scope (the connection token) so responses cached under one
     * Personal Access Token are never served to another — the scope is
     * hashed, never stored in plain text. The scope hash is a SEPARABLE
     * key prefix (`ninetyapi-<scope>-<hash>`) so mutations can invalidate
     * one connection's entries without wiping other tokens' caches
     * ({@see \Jcolombo\NinetyApiPhp\Cache\Cache::clearScope()}).
     *
     * Query/body parts are serialize()d, not json_encode()d — serialize is
     * total (json_encode returns false on NAN/INF/invalid UTF-8, which would
     * collapse distinct bodies onto one key).
     */
    public function makeCacheKey(?string $scope = null): string
    {
        $parts = [
            $this->method->value,
            $this->resourceUrl,
            serialize($this->query),
            serialize($this->body),
        ];
        return 'ninetyapi-' . self::scopePrefix($scope) . '-' . md5(implode('|', $parts));
    }

    /**
     * The filename-safe scope segment used in cache keys for a token.
     */
    public static function scopePrefix(?string $scope): string
    {
        return $scope !== null ? substr(hash('sha256', $scope), 0, 16) : 'global';
    }
}
