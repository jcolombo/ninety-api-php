<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Utility;

use Jcolombo\NinetyApiPhp\Configuration;

/**
 * Client-side rate limiter, keyed per connection.
 *
 * Ninety.io documents a limit of 25 requests per second per user (Thrive
 * plan, per-second window); exceeding it returns 429, and Ninety asks clients
 * to back off at least one second before retrying. The defaults here stay
 * under that ceiling — `minDelayMs` 50 caps bursts at ~20 req/s, with
 * conservative per-minute/per-hour sliding budgets on top — and everything is
 * configurable via the `rateLimit` config block. The limiter is additionally
 * 429-aware: `Retry-After` response headers (seconds or HTTP-date) are
 * honored ahead of the exponential backoff (base `retryDelayMs` 2000ms, so
 * every backoff already exceeds the documented one-second minimum).
 */
class RateLimiter
{
    /** @var array<string, array{timestamps: float[], retryCount: int, retryAfter: ?float}> */
    private static array $state = [];

    public static function waitIfNeeded(string $connectionKey): void
    {
        if (!Configuration::get('rateLimit.enabled', true)) {
            return;
        }

        self::initState($connectionKey);
        $now = microtime(true);

        // 0. Honor a server-provided Retry-After deadline before anything else
        $retryAfter = self::$state[$connectionKey]['retryAfter'];
        if ($retryAfter !== null) {
            if ($retryAfter > $now) {
                usleep((int) (($retryAfter - $now) * 1_000_000));
            }
            self::$state[$connectionKey]['retryAfter'] = null;
            $now = microtime(true);
        }

        // 1. Prune timestamps older than 1 hour
        self::$state[$connectionKey]['timestamps'] = array_values(array_filter(
            self::$state[$connectionKey]['timestamps'],
            fn(float $ts) => ($now - $ts) < 3600
        ));

        $timestamps = self::$state[$connectionKey]['timestamps'];
        $perMinute = Configuration::get('rateLimit.perMinute', 1200);
        $perHour = Configuration::get('rateLimit.perHour', 30000);
        $buffer = Configuration::get('rateLimit.safetyBuffer', 1);

        // Effective budgets clamp to >= 1 so a misconfigured perMinute <=
        // safetyBuffer can't trip the window check on an empty timestamp set
        // (min([]) throws ValueError in PHP 8).
        $minuteBudget = max(1, $perMinute - $buffer);
        $hourBudget = max(1, $perHour - $buffer);

        // 2. Check minute window
        $lastMinute = array_filter($timestamps, fn(float $ts) => ($now - $ts) < 60);
        if (!empty($lastMinute) && count($lastMinute) >= $minuteBudget) {
            $oldest = min($lastMinute);
            $sleepUntil = $oldest + 60;
            if ($sleepUntil > $now) {
                usleep((int) (($sleepUntil - $now) * 1_000_000));
            }
        }

        // 3. Check hour window
        if (!empty($timestamps) && count($timestamps) >= $hourBudget) {
            $oldest = min($timestamps);
            $sleepUntil = $oldest + 3600;
            if ($sleepUntil > $now) {
                usleep((int) (($sleepUntil - $now) * 1_000_000));
            }
        }

        // 4. Enforce minimum delay between requests
        $minDelay = Configuration::get('rateLimit.minDelayMs', 50) / 1000;
        if (!empty($timestamps)) {
            $timeSinceLast = microtime(true) - max($timestamps);
            if ($timeSinceLast < $minDelay) {
                usleep((int) (($minDelay - $timeSinceLast) * 1_000_000));
            }
        }
    }

    public static function recordRequest(string $connectionKey): void
    {
        self::initState($connectionKey);
        self::$state[$connectionKey]['timestamps'][] = microtime(true);
    }

    public static function shouldRetry(string $connectionKey): bool
    {
        self::initState($connectionKey);
        return self::$state[$connectionKey]['retryCount'] < Configuration::get('rateLimit.maxRetries', 3);
    }

    /**
     * Sleep before retrying a 429. Honors a pending server-provided
     * Retry-After deadline when set — including a zero/elapsed deadline
     * (`Retry-After: 0` means "retry now", not "fall back to exponential
     * backoff"); otherwise applies exponential backoff
     * (retryDelayMs * 2^retryCount). Always increments the retry counter.
     */
    public static function waitForRetry(string $connectionKey): void
    {
        self::initState($connectionKey);
        $retryAfter = self::$state[$connectionKey]['retryAfter'];
        $now = microtime(true);

        if ($retryAfter !== null) {
            if ($retryAfter > $now) {
                usleep((int) (($retryAfter - $now) * 1_000_000));
            }
            self::$state[$connectionKey]['retryAfter'] = null;
        } else {
            $retryDelayMs = Configuration::get('rateLimit.retryDelayMs', 2000);
            $retryCount = self::$state[$connectionKey]['retryCount'];
            usleep((int) ($retryDelayMs * (2 ** $retryCount) * 1000));
        }

        self::$state[$connectionKey]['retryCount']++;
    }

    public static function resetRetry(string $connectionKey): void
    {
        self::initState($connectionKey);
        self::$state[$connectionKey]['retryCount'] = 0;
    }

    /**
     * Absorb rate-limit hints from response headers.
     *
     * Parses `Retry-After` (numeric seconds or HTTP-date) into an absolute
     * deadline honored by {@see waitIfNeeded()} / {@see waitForRetry()}.
     * Header names are matched case-insensitively; values may be Guzzle-style
     * string arrays or plain strings.
     */
    public static function updateFromHeaders(string $connectionKey, array $headers): void
    {
        self::initState($connectionKey);

        $normalized = [];
        foreach ($headers as $name => $values) {
            $normalized[strtolower((string) $name)] = is_array($values) ? ($values[0] ?? null) : $values;
        }

        $retryAfter = $normalized['retry-after'] ?? null;
        if ($retryAfter !== null && $retryAfter !== '') {
            if (is_numeric($retryAfter)) {
                $seconds = max(0.0, (float) $retryAfter);
            } else {
                $timestamp = strtotime((string) $retryAfter);
                $seconds = $timestamp === false ? 0.0 : max(0.0, $timestamp - time());
            }
            // Cap the honored delay — a hostile/buggy Retry-After (86400s or a
            // far-future date) must not block the PHP process indefinitely.
            $cap = (float) Configuration::get('rateLimit.maxRetryAfterSeconds', 120);
            if ($cap > 0 && $seconds > $cap) {
                Error::handle(
                    ErrorSeverity::WARN,
                    "Retry-After of {$seconds}s exceeds rateLimit.maxRetryAfterSeconds ({$cap}s); capping"
                );
                $seconds = $cap;
            }
            self::$state[$connectionKey]['retryAfter'] = microtime(true) + $seconds;
        }
    }

    /**
     * The pending Retry-After deadline (absolute microtime), if any.
     */
    public static function getRetryAfter(string $connectionKey): ?float
    {
        self::initState($connectionKey);
        return self::$state[$connectionKey]['retryAfter'];
    }

    public static function reset(?string $connectionKey = null): void
    {
        if ($connectionKey === null) {
            self::$state = [];
        } else {
            unset(self::$state[$connectionKey]);
        }
    }

    private static function initState(string $connectionKey): void
    {
        if (!isset(self::$state[$connectionKey])) {
            self::$state[$connectionKey] = [
                'timestamps' => [],
                'retryCount' => 0,
                'retryAfter' => null,
            ];
        }
    }
}
