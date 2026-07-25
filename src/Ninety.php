<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\ServerException;
use Jcolombo\NinetyApiPhp\Cache\Cache;
use Jcolombo\NinetyApiPhp\Cache\ScrubCache;
use Jcolombo\NinetyApiPhp\Entity\AbstractResource;
use Jcolombo\NinetyApiPhp\Entity\EntityMap;
use Jcolombo\NinetyApiPhp\Utility\Error;
use Jcolombo\NinetyApiPhp\Utility\ErrorSeverity;
use Jcolombo\NinetyApiPhp\Utility\HttpMethod;
use Jcolombo\NinetyApiPhp\Utility\Log;
use Jcolombo\NinetyApiPhp\Utility\RateLimiter;
use Jcolombo\NinetyApiPhp\Utility\RequestAbstraction;
use Jcolombo\NinetyApiPhp\Utility\RequestResponse;
use JsonException;
use RuntimeException;

/**
 * Entry point / connection for the Ninety.io public API (v1).
 *
 * Authenticates with a Personal Access Token (Bearer). Generate one at
 * https://app.ninety.io/settings/user/developer-settings.
 *
 *   $ninety = Ninety::connect($token);
 *   $issues = $ninety->issues()->fetch();          // typed entity layer
 *   $teams  = $ninety->get('teams');               // raw escape hatch
 *
 * One instance exists per token (singleton-per-token). All requests flow
 * through {@see execute()}: cache check → rate limit → Guzzle → 429 retry →
 * error mapping → cache store/invalidate.
 */
class Ninety
{
    /** @var array<string, self> Reused connections keyed by token + base URL. */
    private static array $connections = [];

    private string $token;

    private string $connectionUrl;

    private string $connectionName;

    private ?Client $client = null;

    /** @var mixed Optional Guzzle handler / HandlerStack override (testing hook). */
    private mixed $handler = null;

    private function __construct() {}

    /**
     * Singleton factory. Returns the existing instance for a token or creates one.
     */
    public static function connect(string $token, ?string $url = null): self
    {
        if ($token === '') {
            throw new RuntimeException('A Ninety.io Personal Access Token is required.');
        }
        $resolvedUrl = $url ?? (string) Configuration::get('connection.url');
        $key = self::connectionKey($token, $resolvedUrl);
        if (isset(self::$connections[$key])) {
            return self::$connections[$key];
        }

        $instance = new self();
        $instance->token = $token;
        $instance->connectionUrl = $resolvedUrl;
        $last5 = substr($token, -5);
        $instance->connectionName = "NinetyApi-***{$last5}";

        Log::onlyIf((bool) Configuration::get('log.connections', false))
            ->log("Connection created: {$instance->connectionName}", ['url' => $instance->connectionUrl]);

        self::$connections[$key] = $instance;
        return $instance;
    }

    /**
     * Drop cached connection instances — all of them, or every connection for
     * one token (across any base URLs it was connected with).
     */
    public static function disconnect(?string $token = null): void
    {
        if ($token === null) {
            self::$connections = [];
            return;
        }
        foreach (self::$connections as $key => $instance) {
            if ($instance->token === $token) {
                unset(self::$connections[$key]);
            }
        }
    }

    private static function connectionKey(string $token, string $url): string
    {
        return hash('sha256', $token . '|' . rtrim($url, '/'));
    }

    public function connectionName(): string
    {
        return $this->connectionName;
    }

    public function getUrl(): string
    {
        return $this->connectionUrl;
    }

    // -------------------------------------------------------------------
    // Core pipeline
    // -------------------------------------------------------------------

    /**
     * Execute an abstracted request through the full pipeline:
     * cache check → rate-limit wait → Guzzle call → 429 retry (Retry-After
     * aware) → error mapping → cache store / invalidate.
     */
    public function execute(RequestAbstraction $request): RequestResponse
    {
        $startTime = microtime(true);
        $useCache = Cache::isEnabled();

        // 1. Cache check (GET always; POST-query only behind cache.queryPosts)
        // Keys are scoped by token so connections never share cached responses.
        if ($useCache && $request->isCacheable()) {
            $cacheKey = $request->makeCacheKey($this->token);
            $cached = Cache::fetch($cacheKey);
            if ($cached !== null) {
                return new RequestResponse(
                    success: $cached->success,
                    body: $cached->body,
                    headers: $cached->headers,
                    responseCode: $cached->responseCode,
                    responseReason: $cached->responseReason,
                    responseTime: $cached->responseTime,
                    request: $request,
                    fromCacheKey: $cacheKey,
                );
            }
        }

        // 2. Rate-limit wait (honors pending Retry-After, sliding windows, min delay)
        RateLimiter::waitIfNeeded($this->token);

        // 3. Execute Guzzle request
        try {
            $options = [];
            $payload = $request->data ?? $request->body;
            if ($payload !== null) {
                $options['json'] = $payload;
            }
            if (!empty($request->query)) {
                $options['query'] = $request->query;
            }

            $guzzleResponse = $this->getClient()->request(
                $request->method->value,
                ltrim($request->resourceUrl, '/'),
                $options
            );

            $responseCode = $guzzleResponse->getStatusCode();
            $headers = $guzzleResponse->getHeaders();
            $body = $this->decodeBody($guzzleResponse->getBody()->getContents());
            $elapsed = microtime(true) - $startTime;

            // 4. Record successful request against the rate limiter
            RateLimiter::recordRequest($this->token);
            RateLimiter::resetRetry($this->token);
            RateLimiter::updateFromHeaders($this->token, $headers);

            $response = new RequestResponse(
                success: $responseCode >= 200 && $responseCode < 300,
                body: $body,
                headers: $headers,
                responseCode: $responseCode,
                responseReason: $guzzleResponse->getReasonPhrase(),
                responseTime: $elapsed,
                request: $request,
            );

            // 5. Log request
            Log::onlyIf(
                (bool) Configuration::get('enabled.logging', false)
                && (bool) Configuration::get('log.requests', true)
            )->log("{$request->method->value} {$request->resourceUrl}", [
                'status' => $responseCode,
                'time' => round($elapsed, 3),
            ]);

            // 6. Cache store (cacheable reads) / invalidate (mutations)
            if ($useCache) {
                if ($request->isCacheable() && $response->success) {
                    Cache::store($request->makeCacheKey($this->token), $response);
                } elseif ($request->isMutation()) {
                    ScrubCache::invalidate($request->resourceUrl, $this->token);
                }
            }

            return $response;
        } catch (ClientException $e) {
            // The request reached the server, so it counts against the
            // sliding-window budgets — otherwise a 4xx loop is never throttled.
            RateLimiter::recordRequest($this->token);

            $statusCode = $e->getResponse()->getStatusCode();

            // 429: absorb Retry-After, back off, and retry until maxRetries.
            // Mutations are retried too — an HTTP 429 means the request was
            // rejected before processing, so re-sending cannot double-apply.
            if ($statusCode === 429) {
                RateLimiter::updateFromHeaders($this->token, $e->getResponse()->getHeaders());
                if (RateLimiter::shouldRetry($this->token)) {
                    RateLimiter::waitForRetry($this->token);
                    return $this->execute($request);
                }
                RateLimiter::resetRetry($this->token);
            }

            return $this->failureFromResponse($e, $request, $startTime);
        } catch (ServerException $e) {
            // 5xx responses reached (and cost) the server — record them too.
            RateLimiter::recordRequest($this->token);
            return $this->failureFromResponse($e, $request, $startTime);
        } catch (ConnectException $e) {
            $response = new RequestResponse(
                success: false,
                body: null,
                headers: [],
                responseCode: 0,
                responseReason: $e->getMessage(),
                responseTime: microtime(true) - $startTime,
                request: $request,
            );
            Error::handle(ErrorSeverity::FATAL, 'Connection failed: ' . $e->getMessage());
            return $response;
        } catch (GuzzleException $e) {
            $response = new RequestResponse(
                success: false,
                body: null,
                headers: [],
                responseCode: 0,
                responseReason: $e->getMessage(),
                responseTime: microtime(true) - $startTime,
                request: $request,
            );
            Error::handle(ErrorSeverity::FATAL, 'Request failed: ' . $e->getMessage());
            return $response;
        }
    }

    // -------------------------------------------------------------------
    // Raw escape hatches (returns decoded body — full pipeline still applies)
    // -------------------------------------------------------------------

    /**
     * Build and execute a raw request through the full pipeline.
     *
     * POST payloads sent to a `…/query` path are treated as read-via-POST
     * query DTOs (cacheable behind config, never invalidate); everything else
     * is a mutation payload.
     */
    public function request(
        HttpMethod|string $method,
        string $path,
        ?array $payload = null,
        array $query = []
    ): RequestResponse {
        if (is_string($method)) {
            $method = HttpMethod::from(strtoupper($method));
        }
        $path = trim($path, '/');

        $isQueryPost = $method === HttpMethod::POST && RequestAbstraction::isQueryPath($path);

        return $this->execute(new RequestAbstraction(
            method: $method,
            resourceUrl: $path,
            data: $isQueryPost ? null : $payload,
            // Normalize a null payload to [] so a body-less POST to a …/query
            // path still classifies as a read (not a cache-invalidating mutation)
            body: $isQueryPost ? ($payload ?? []) : null,
            query: $query,
        ));
    }

    /** @param array<string, mixed> $query */
    public function get(string $path, array $query = []): mixed
    {
        return $this->request(HttpMethod::GET, $path, null, $query)->body;
    }

    /** @param array<string, mixed> $body */
    public function post(string $path, array $body = []): mixed
    {
        return $this->request(HttpMethod::POST, $path, $body)->body;
    }

    /** @param array<string, mixed> $body */
    public function patch(string $path, array $body = []): mixed
    {
        return $this->request(HttpMethod::PATCH, $path, $body)->body;
    }

    public function delete(string $path): mixed
    {
        return $this->request(HttpMethod::DELETE, $path)->body;
    }

    // -------------------------------------------------------------------
    // Typed resource facades (resolved through the configurable classMap)
    // -------------------------------------------------------------------

    /** Issues collection — POST /issues/query + CRUD. */
    public function issues(): object
    {
        return $this->entity('issues');
    }

    /** To-Dos collection — POST /todos/query + CRUD. */
    public function todos(): object
    {
        return $this->entity('todos');
    }

    /** Rocks collection — POST /rocks/query + CRUD (delete returns entity). */
    public function rocks(): object
    {
        return $this->entity('rocks');
    }

    /** Milestone resource — create/get/patch only (API has no delete/query). */
    public function milestones(): object
    {
        return $this->entity('milestone');
    }

    /** Scorecard KPIs collection — query + score/note upsert sub-resources. */
    public function kpis(): object
    {
        return $this->entity('kpis');
    }

    /** Teams collection — GET /teams list only. */
    public function teams(): object
    {
        return $this->entity('teams');
    }

    /** User resource — GET /users/{id} only. */
    public function users(): object
    {
        return $this->entity('user');
    }

    /**
     * Resolve a classMap entry into a bound resource/collection instance.
     * Host apps may substitute their own subclasses via the `classMap` config.
     */
    private function entity(string $key): object
    {
        $entry = Configuration::get("classMap.entity.{$key}");
        if (!is_array($entry)) {
            throw new RuntimeException("No classMap entry configured for entity key '{$key}'.");
        }

        $class = $entry['collection'] ?? $entry['resource'] ?? null;
        if ($class === true) {
            // `collection: true` shorthand → the configured default collection.
            $class = Configuration::get('classMap.defaultCollection');
        }
        if (!is_string($class) || !class_exists($class)) {
            throw new RuntimeException(
                "Entity support for '{$key}' is not available yet (class not found: "
                    . (is_string($class) ? $class : 'null') . ').'
            );
        }

        // Collection entries carry a resourceKey — resolve it through the
        // classMap so resource overloads flow into facade-built collections
        // (and so the default collection gets the resource class it requires).
        // Only a VALID mapped resource is passed explicitly; anything else
        // falls through to the collection's own map-resolution, which WARNs
        // and falls back to its RESOURCE_CLASS constant.
        if (($entry['type'] ?? null) === 'collection' && is_string($entry['resourceKey'] ?? null)) {
            $resource = EntityMap::resource($entry['resourceKey']);
            if (is_string($resource) && is_subclass_of($resource, AbstractResource::class)) {
                return new $class($this, $resource);
            }
        }

        return new $class($this);
    }

    // -------------------------------------------------------------------
    // Internals
    // -------------------------------------------------------------------

    /**
     * Override the Guzzle handler (e.g. a MockHandler stack in tests).
     * Resets the built client so the next request uses the new handler.
     */
    public function setHandler(mixed $handler): void
    {
        $this->handler = $handler;
        $this->client = null;
    }

    /**
     * Decode a raw response body. Empty bodies (204) yield null. Invalid JSON
     * and non-array scalars dispatch a WARN and yield null — never throw.
     */
    private function decodeBody(string $rawBody): ?array
    {
        // trim(): proxies may pad 204/empty bodies with whitespace/newlines —
        // treat those as absent rather than dispatching an invalid-JSON WARN.
        if (trim($rawBody) === '') {
            return null;
        }

        try {
            $decoded = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            Error::handle(ErrorSeverity::WARN, 'Ninety API returned invalid JSON: ' . $e->getMessage());
            return null;
        }

        if (!is_array($decoded)) {
            Error::handle(ErrorSeverity::WARN, 'Ninety API returned a non-array JSON body; treating as empty.');
            return null;
        }

        return $decoded;
    }

    /**
     * Map a 4xx/5xx Guzzle exception into a failure RequestResponse and
     * dispatch it through the configured error handlers.
     */
    private function failureFromResponse(
        BadResponseException $e,
        RequestAbstraction $request,
        float $startTime
    ): RequestResponse {
        $guzzleResponse = $e->getResponse();

        $response = new RequestResponse(
            success: false,
            body: $this->decodeBody($guzzleResponse->getBody()->getContents()),
            headers: $guzzleResponse->getHeaders(),
            responseCode: $guzzleResponse->getStatusCode(),
            responseReason: $guzzleResponse->getReasonPhrase(),
            responseTime: microtime(true) - $startTime,
            request: $request,
        );

        Error::handleApiError($response);
        return $response;
    }

    private function getClient(): Client
    {
        if ($this->client === null) {
            $config = [
                'base_uri' => rtrim($this->connectionUrl, '/') . '/',
                'timeout' => (float) Configuration::get('connection.timeout', 30),
                'verify' => (bool) Configuration::get('connection.verify', true),
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->token,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ],
                'http_errors' => true,
            ];
            if ($this->handler !== null) {
                $config['handler'] = $this->handler;
            }
            $this->client = new Client($config);
        }
        return $this->client;
    }
}
