<?php

/**
 * Example 03: Query Builder & Filtering
 *
 * Demonstrates:
 * - The fluent builder: where() / search() / sort() / limit() / fetch()
 * - The three response shapes (paginated envelope, bare array, teamId map)
 * - Per-domain pagination dialects (0-based pageIndex vs To-Dos 1-based page)
 * - fetch() (one page) vs fetchAll() (auto-paginate)
 * - Collection helpers: first(), flatten(), totalCount(), iteration
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Jcolombo\NinetyApiPhp\Enum\IntervalCode;
use Jcolombo\NinetyApiPhp\Enum\SortDirection;
use Jcolombo\NinetyApiPhp\Ninety;

$ninety = Ninety::connect(getenv('NINETY_ACCESS_TOKEN') ?: 'your-personal-access-token');

// ── Issues: paginated envelope, 0-based pageIndex ────────────────────────
// POST /issues/query → {items[], totalCount, params}

$issues = $ninety->issues()
    ->where('intervalCode', IntervalCode::SHORT_TERM)  // query filter uses the RESPONSE field name
    ->search('server')                                 // free text → searchText
    ->sort('createdDate', SortDirection::DESC)         // → sortField/sortDirection
    ->limit(0, 10)                                     // pageIndex 0, pageSize 10
    ->fetch();                                         // ONE page

echo "Issues: page of " . count($issues) . " / {$issues->totalCount()} total\n";
foreach ($issues as $id => $issue) {
    echo "  [{$id}] {$issue->title}\n";
}

// Filter by team: single Id or comma-separated list; omit for all teams.
// $ninety->issues()->where('teamId', "{$teamIdA},{$teamIdB}")->fetch();

// ── To-Dos: bare array, 1-based page, lowercase sort/order ───────────────
// POST /todos/query → raw JSON array (no envelope). limit() takes the 1-based
// page here; sort() maps to lowercase `sort`/`order` automatically.

$todos = $ninety->todos()
    ->where('completed', false)
    ->where('isPersonal', false)
    ->sort('dueDate', 'ASC')          // sent as sort=dueDate&order=asc (in the DTO body)
    ->limit(1, 25)                    // page 1 (first page), pageSize 25 (max 100)
    ->fetch();

echo "\nOpen team To-Dos on page 1: " . count($todos) . "\n";
echo 'Titles: ' . implode(' | ', array_slice($todos->flatten('title'), 0, 3)) . " …\n";

// ── fetchAll(): auto-pagination ──────────────────────────────────────────
// Pages until exhausted — paginated envelopes stop at the server totalCount,
// bare arrays (To-Dos) stop on a short/empty page. Spends real rate-limit
// budget: use deliberately.

$allTodos = $ninety->todos()->where('completed', false)->fetchAll();
echo "\nAll open To-Dos: " . count($allTodos)
    . ' (fetchedAll: ' . ($allTodos->hasFetchedAll() ? 'yes' : 'no') . ")\n";

// ── Teams: the lone GET list ─────────────────────────────────────────────
// GET /teams has no query DTO — where()/sort()/limit() have no server effect
// and fetchAll() is a single request.

$firstTeam = $ninety->teams()->fetch()->first();
echo "\nFirst team: " . ($firstTeam?->name ?? '(none)') . "\n";

// Collections are ArrayAccess (keyed by resource ID) + JsonSerializable:
if ($firstTeam !== null) {
    $teams = $ninety->teams()->fetch();
    echo "Lookup by ID works: " . $teams[$firstTeam->id]->name . "\n";
    echo 'JSON: ' . substr(json_encode($teams), 0, 80) . "…\n";
}

Ninety::disconnect();
