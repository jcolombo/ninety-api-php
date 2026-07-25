<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp;

use Jcolombo\NinetyApiPhp\Utility\HttpMethod;
use Jcolombo\NinetyApiPhp\Utility\RequestAbstraction;
use Jcolombo\NinetyApiPhp\Utility\RequestResponse;

/**
 * Static request builder — constructs RequestAbstraction objects and
 * delegates execution to a {@see Ninety} connection.
 *
 * Ninety reads lists via POST `…/query` endpoints (JSON query DTO body), so
 * this facade exposes {@see query()} instead of a GET-based `list()`, and
 * updates use PATCH (Ninety's update verb) instead of PUT.
 */
class Request
{
    /**
     * GET a single resource by ID (e.g. "issues" + "abc123" → GET issues/abc123).
     *
     * @param array<string, mixed> $query URL query-string parameters
     */
    public static function fetch(
        Ninety $connection,
        string $resourcePath,
        string $id,
        array $query = []
    ): RequestResponse {
        return $connection->execute(new RequestAbstraction(
            method: HttpMethod::GET,
            resourceUrl: self::buildUrl($resourcePath, $id),
            query: $query,
        ));
    }

    /**
     * Read-via-POST query (e.g. "issues" → POST issues/query with a DTO body).
     * Nested resources work the same way ("scorecard/kpis" → POST scorecard/kpis/query).
     *
     * @param array<string, mixed> $body  Query DTO payload
     * @param array<string, mixed> $query URL query-string parameters
     */
    public static function query(
        Ninety $connection,
        string $resourcePath,
        array $body = [],
        array $query = []
    ): RequestResponse {
        return $connection->execute(new RequestAbstraction(
            method: HttpMethod::POST,
            resourceUrl: self::buildUrl($resourcePath, 'query'),
            body: $body,
            query: $query,
        ));
    }

    /**
     * POST a new resource.
     *
     * @param array<string, mixed> $data  Creation payload
     * @param array<string, mixed> $query URL query-string parameters
     */
    public static function create(
        Ninety $connection,
        string $resourcePath,
        array $data,
        array $query = []
    ): RequestResponse {
        return $connection->execute(new RequestAbstraction(
            method: HttpMethod::POST,
            resourceUrl: self::buildUrl($resourcePath),
            data: $data,
            query: $query,
        ));
    }

    /**
     * PATCH an existing resource (Ninety uses PATCH, not PUT).
     *
     * @param array<string, mixed> $data Partial update payload
     */
    public static function update(
        Ninety $connection,
        string $resourcePath,
        string $id,
        array $data
    ): RequestResponse {
        return $connection->execute(new RequestAbstraction(
            method: HttpMethod::PATCH,
            resourceUrl: self::buildUrl($resourcePath, $id),
            data: $data,
        ));
    }

    /**
     * DELETE a resource. Most Ninety deletes return 204 (null body); Rocks
     * return 200 with the deleted entity — the body passes through either way.
     */
    public static function delete(
        Ninety $connection,
        string $resourcePath,
        string $id
    ): RequestResponse {
        return $connection->execute(new RequestAbstraction(
            method: HttpMethod::DELETE,
            resourceUrl: self::buildUrl($resourcePath, $id),
        ));
    }

    /**
     * Execute a custom request against any path (sub-resource upserts, future
     * endpoints, …).
     *
     * @param ?array<string, mixed> $payload     JSON body payload
     * @param array<string, mixed>  $query       URL query-string parameters
     * @param ?bool                 $isQueryPost Force payload into the query-DTO
     *                                           slot (null = auto-detect from a
     *                                           `…/query` path suffix)
     */
    public static function custom(
        Ninety $connection,
        HttpMethod|string $method,
        string $url,
        ?array $payload = null,
        array $query = [],
        ?bool $isQueryPost = null
    ): RequestResponse {
        if (is_string($method)) {
            $method = HttpMethod::from(strtoupper($method));
        }
        $url = self::buildUrl($url);

        $asQuery = $method === HttpMethod::POST
            && ($isQueryPost ?? RequestAbstraction::isQueryPath($url));

        return $connection->execute(new RequestAbstraction(
            method: $method,
            resourceUrl: $url,
            data: $asQuery ? null : $payload,
            // Null → [] so body-less query POSTs still classify as reads
            body: $asQuery ? ($payload ?? []) : null,
            query: $query,
        ));
    }

    /**
     * Join path segments, trimming stray slashes. The suffix (a dynamic value
     * — resource ID or fixed verb like "query") is rawurlencoded so an ID
     * containing `/`, `?`, `#`, or spaces cannot rewrite the request path.
     * The resource path itself is NOT encoded (it legitimately contains
     * slashes, e.g. "scorecard/kpis").
     */
    private static function buildUrl(string $resourcePath, ?string $suffix = null): string
    {
        $url = trim($resourcePath, '/');
        if ($suffix !== null && $suffix !== '') {
            $url .= '/' . rawurlencode(trim($suffix, '/'));
        }
        return $url;
    }
}
