<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp;

use GuzzleHttp\Client;
use JsonException;
use RuntimeException;

/**
 * Entry point for the Ninety.io public API (v1).
 *
 * Authenticates with a Personal Access Token (Bearer). Generate one at
 * https://app.ninety.io/settings/user/developer-settings.
 *
 *   $ninety = Ninety::connect($token);
 *   $teams  = $ninety->get('teams');
 *
 * NOTE: This is an early stub — only the connection layer and a generic
 * request helper are implemented. Typed resource endpoints (Rocks, Issues,
 * To-Dos, Scorecard, …) are not built yet.
 */
class Ninety
{
    /** @var array<string, self> Reused connections keyed by token. */
    private static array $connections = [];

    private string $token;

    private string $connectionUrl;

    private string $connectionName;

    private ?Client $client = null;

    private function __construct() {}

    /**
     * Singleton factory. Returns the existing instance for a token or creates one.
     */
    public static function connect(string $token, ?string $url = null): self
    {
        if ($token === '') {
            throw new RuntimeException('A Ninety.io Personal Access Token is required.');
        }
        if (isset(self::$connections[$token])) {
            return self::$connections[$token];
        }

        $instance = new self();
        $instance->token = $token;
        $instance->connectionUrl = $url ?? (string) Configuration::get('connection.url');
        $last5 = substr($token, -5);
        $instance->connectionName = "NinetyApi-***{$last5}";

        self::$connections[$token] = $instance;
        return $instance;
    }

    public static function disconnect(?string $token = null): void
    {
        if ($token === null) {
            self::$connections = [];
            return;
        }
        unset(self::$connections[$token]);
    }

    public function connectionName(): string
    {
        return $this->connectionName;
    }

    /**
     * Perform a request against the API and return the decoded JSON body.
     *
     * @param string               $method HTTP verb (GET, POST, PATCH, DELETE)
     * @param string               $path   Path relative to the API base (e.g. "teams")
     * @param array<string, mixed> $options Guzzle request options (json, query, …)
     *
     * @return mixed Decoded response body
     */
    public function request(string $method, string $path, array $options = []): mixed
    {
        $response = $this->client()->request(strtoupper($method), ltrim($path, '/'), $options);
        $body = (string) $response->getBody();
        if ($body === '') {
            return null;
        }

        try {
            return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('Ninety API returned invalid JSON: ' . $e->getMessage(), 0, $e);
        }
    }

    /** @param array<string, mixed> $query */
    public function get(string $path, array $query = []): mixed
    {
        return $this->request('GET', $path, $query === [] ? [] : ['query' => $query]);
    }

    /** @param array<string, mixed> $body */
    public function post(string $path, array $body = []): mixed
    {
        return $this->request('POST', $path, ['json' => $body]);
    }

    /** @param array<string, mixed> $body */
    public function patch(string $path, array $body = []): mixed
    {
        return $this->request('PATCH', $path, ['json' => $body]);
    }

    public function delete(string $path): mixed
    {
        return $this->request('DELETE', $path);
    }

    private function client(): Client
    {
        if ($this->client === null) {
            $this->client = new Client([
                'base_uri' => rtrim($this->connectionUrl, '/') . '/',
                'timeout' => (float) Configuration::get('connection.timeout', 30),
                'verify' => (bool) Configuration::get('connection.verify', true),
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->token,
                    'Accept' => 'application/json',
                ],
            ]);
        }
        return $this->client;
    }
}
