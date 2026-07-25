<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Cache;

use Jcolombo\NinetyApiPhp\Utility\RequestAbstraction;

class ScrubCache
{
    /**
     * Invalidate cache entries after a mutation (create/update/delete).
     *
     * Clears every entry for the mutating connection's token scope — full
     * scope clears (not URL-prefix matching) because Ninety's cross-domain
     * relationships (Rocks ↔ Milestones, KPIs ↔ Scores/Notes) would make
     * partial invalidation risk stale related data. Scoping by token keeps a
     * mutation on connection A from wiping connection B's cached reads in
     * multi-token processes. When no token is provided, the entire cache is
     * cleared (conservative fallback).
     *
     * Custom backends needing granular invalidation can implement their own
     * clear callable via Cache::registerCacheMethods().
     */
    public static function invalidate(string $resourceUrl, ?string $token = null): void
    {
        if (!Cache::isEnabled()) {
            return;
        }

        if ($token !== null) {
            Cache::clearScope(RequestAbstraction::scopePrefix($token));
            return;
        }

        Cache::clear();
    }
}
