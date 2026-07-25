<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Utility;

/**
 * Immutable result of an executed API request.
 *
 * Note: several Ninety endpoints return non-object JSON bodies (bare arrays
 * for To-Dos/Teams, teamId-keyed maps for Rocks) — {@see $body} holds the
 * decoded array either way. 204 responses have a null body.
 */
class RequestResponse
{
    public function __construct(
        public readonly bool $success,
        public readonly ?array $body,
        public readonly array $headers,
        public readonly int $responseCode,
        public readonly string $responseReason,
        public readonly float $responseTime,
        public readonly RequestAbstraction $request,
        public readonly ?string $fromCacheKey = null,
    ) {}

    public function validBody(string $key, int $minQty = 0): bool
    {
        if ($this->body === null || !isset($this->body[$key])) {
            return false;
        }
        if ($minQty > 0 && is_array($this->body[$key])) {
            return count($this->body[$key]) >= $minQty;
        }
        return true;
    }

    /**
     * True when the response body itself is a list (bare-array envelope,
     * e.g. GET /teams or POST /todos/query).
     */
    public function isListBody(): bool
    {
        return $this->body !== null && array_is_list($this->body);
    }
}
