<?php

/**
 * Example 04: Rocks & Milestones
 *
 * Demonstrates:
 * - Rocks query: teamId-keyed response, flattened + groupedByTeam()
 * - Rock create: wrapped payload {rock: {...}, addCreatorToFollowersList}
 * - Rock delete: returns 200 + the soft-deleted entity (not 204)
 * - Milestones: create/get/patch only (no delete/query in the API),
 *   embedded milestones via Rock::milestones()
 *
 * NOTE: This script CREATES and DELETES real records in your Ninety account.
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Jcolombo\NinetyApiPhp\Entity\Resource\Milestone;
use Jcolombo\NinetyApiPhp\Entity\Resource\Rock;
use Jcolombo\NinetyApiPhp\Enum\RockLevelCode;
use Jcolombo\NinetyApiPhp\Enum\RockQuarter;
use Jcolombo\NinetyApiPhp\Enum\RockSortField;
use Jcolombo\NinetyApiPhp\Enum\RockStatusCode;
use Jcolombo\NinetyApiPhp\Enum\SortDirection;
use Jcolombo\NinetyApiPhp\Ninety;

$ninety = Ninety::connect(getenv('NINETY_ACCESS_TOKEN') ?: 'your-personal-access-token');

// ── Query Rocks ──────────────────────────────────────────────────────────
// POST /rocks/query responds with an object keyed by teamId → Rock[].
// The collection flattens it into one iterable set AND keeps the grouping.
// The DTO requires sortField/sortDirection/pageSize/pageIndex — the SDK
// supplies the API defaults (dueDate/DESC, page 0, size 10) automatically.

$rocks = $ninety->rocks()
    ->where('statusCode', RockStatusCode::ON_TRACK)
    ->where('archived', false)
    ->sort(RockSortField::DUE_DATE, SortDirection::ASC)
    ->limit(0, 50)                                     // pageSize max is 200
    ->fetch();

echo count($rocks) . " on-track Rock(s):\n";
foreach ($rocks->groupedByTeam() as $teamId => $teamRocks) {
    echo "  Team {$teamId}: " . count($teamRocks) . " rock(s)\n";
}

// ── Create a Rock ────────────────────────────────────────────────────────
// The create body is wrapped: {rock: {...}, addCreatorToFollowersList}.
// Required: teamId, title, dueDate, statusCode, levelCode, quarter.

$team = $ninety->teams()->fetch()->first();
if ($team === null) {
    echo "No teams visible to this token — stopping.\n";
    exit(0);
}

$rock = Rock::new($ninety)
    ->set('teamId', $team->id)
    ->set('title', 'SDK example: launch the new pricing page')
    ->set('dueDate', date('Y-m-d\T00:00:00.000\Z', strtotime('+90 days')))
    ->set('statusCode', RockStatusCode::ON_TRACK)
    ->set('levelCode', RockLevelCode::USER)
    ->set('quarter', RockQuarter::Q3)
    ->addCreatorToFollowers()          // the wrapper flag (outside the rock data)
    ->create();

echo "\nCreated Rock {$rock->id()} (note: Rocks use the _id field)\n";

// ── Milestones: checkpoints on a Rock ────────────────────────────────────
// Required create fields: rockId, title, dueDate, teamId.

$milestone = Milestone::new($ninety)
    ->set('rockId', $rock->id())
    ->set('teamId', $team->id)
    ->set('title', 'Draft the page copy')
    ->set('dueDate', date('Y-m-d\T00:00:00.000\Z', strtotime('+30 days')))
    ->create();
echo "Created Milestone {$milestone->id()}\n";

// Update it — completedDate is required when setting isDone true.
$milestone
    ->set('isDone', true)
    ->set('completedDate', date('Y-m-d\T00:00:00.000\Z'))
    ->update();
echo "Milestone marked done.\n";

// There is NO milestone delete or list endpoint. delete() is guarded — it
// dispatches a FATAL error and never hits the network:
$milestone->delete();   // → "[fatal] Milestone does not support delete()…"

// Find milestones through their parent Rock (responses embed them):
$refetched = Rock::new($ninety)->fetch($rock->id());
echo 'Rock has ' . count($refetched->milestones()) . " embedded milestone(s)\n";

// ── Delete the Rock ──────────────────────────────────────────────────────
// DELETE /rocks/{id} returns 200 with the soft-deleted Rock — the entity
// re-hydrates, so its post-delete state is readable.

$success = $refetched->delete();
echo 'Rock deleted: ' . ($success ? 'yes' : 'no')
    . ' (deleted flag: ' . var_export($refetched->deleted, true) . ")\n";

Ninety::disconnect();
