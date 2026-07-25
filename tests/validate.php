<?php

/**
 * Live smoke runner (read-only) — invoked via ./tests/validate.
 *
 * Hits every READ endpoint of the real Ninety API to prove the SDK's wiring
 * (auth, pipeline, envelope unwrapping, hydration) against production:
 *
 *   GET  /teams
 *   POST /issues/query
 *   POST /todos/query
 *   POST /rocks/query
 *   POST /scorecard/kpis/query
 *   GET  /users/{id}      (only when an id can be derived from query results)
 *   GET  /issues/{id}     (only when the issues query returned one)
 *
 * No records are created, modified, or deleted. Gated on a token from
 * NINETY_ACCESS_TOKEN or testing.token in ./ninetyapi.config.json — exits 0
 * with a SKIPPED notice when absent.
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Entity\Resource\Issue;
use Jcolombo\NinetyApiPhp\Ninety;

$verbose = in_array('--verbose', $argv, true) || in_array('-v', $argv, true);

// ── Token resolution (env → local untracked config) ─────────────────────
Configuration::reset();
Configuration::overload(dirname(__DIR__));   // ./ninetyapi.config.json if present

$token = getenv('NINETY_ACCESS_TOKEN') ?: (string) (Configuration::get('testing.token') ?? '');

if ($token === '') {
    echo "SKIPPED: no Ninety token configured.\n";
    echo "  Set NINETY_ACCESS_TOKEN, or put {\"testing\":{\"token\":\"…\"}} in ./ninetyapi.config.json\n";
    exit(0);
}

// Keep smoke runs polite and deterministic: no cache, default rate limiting.
Configuration::set('enabled.cache', false);

$ninety = Ninety::connect($token);
echo "Live smoke run against {$ninety->getUrl()} as {$ninety->connectionName()}\n\n";

$passed = 0;
$failed = 0;

/** @var callable(string, callable():string): void $check */
$check = function (string $label, callable $fn) use (&$passed, &$failed, $verbose): void {
    try {
        $detail = $fn();
        $passed++;
        echo "  PASS  {$label}" . ($verbose && $detail !== '' ? " — {$detail}" : '') . "\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  FAIL  {$label} — {$e->getMessage()}\n";
    }
};

$issueUserId = null;
$issueId = null;

$check('GET /teams', function () use ($ninety): string {
    $teams = $ninety->teams()->fetch();
    if (count($teams) === 0) {
        throw new RuntimeException('no teams returned (token has no visible teams?)');
    }
    $first = $teams->first();
    if ($first->id === null || $first->name === null) {
        throw new RuntimeException('team missing id/name');
    }
    return count($teams) . ' team(s), first: ' . $first->name;
});

$check('POST /issues/query', function () use ($ninety, &$issueUserId, &$issueId): string {
    $issues = $ninety->issues()->limit(0, 5)->fetch();
    $first = $issues->first();
    if ($first !== null) {
        $issueUserId = $first->userId;
        $issueId = $first->id();
    }
    return count($issues) . ' of ' . $issues->totalCount() . ' issue(s)';
});

$check('POST /todos/query', function () use ($ninety): string {
    $todos = $ninety->todos()->limit(1, 5)->fetch();
    return count($todos) . ' to-do(s) on page 1';
});

$check('POST /rocks/query', function () use ($ninety): string {
    $rocks = $ninety->rocks()->limit(0, 5)->fetch();
    return count($rocks) . ' rock(s) across ' . count($rocks->groupedByTeam()) . ' team group(s)';
});

$check('POST /scorecard/kpis/query', function () use ($ninety): string {
    $kpis = $ninety->kpis()->limit(0, 5)->fetch();
    return count($kpis) . ' of ' . $kpis->totalCount() . ' KPI(s)';
});

if ($issueId !== null) {
    $check("GET /issues/{id}", function () use ($ninety, $issueId): string {
        $issue = Issue::new($ninety)->fetch($issueId);
        if ($issue->id() !== $issueId) {
            throw new RuntimeException("fetched id mismatch ({$issue->id()} !== {$issueId})");
        }
        return (string) $issue->title;
    });
} else {
    echo "  SKIP  GET /issues/{id} — no issue available to fetch\n";
}

if ($issueUserId !== null) {
    $check('GET /users/{id}', function () use ($ninety, $issueUserId): string {
        $user = $ninety->users()->fetch($issueUserId);
        if ($user->id() === null) {
            throw new RuntimeException('user did not hydrate');
        }
        return trim("{$user->firstName} {$user->lastName}") . " <{$user->primaryEmail}>";
    });
} else {
    echo "  SKIP  GET /users/{id} — no userId available from issues\n";
}

Ninety::disconnect();

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
