<?php

/**
 * Example 02: CRUD Lifecycles (To-Dos & Issues)
 *
 * Demonstrates:
 * - Create → fetch → update → delete on a To-Do
 * - Issue create with the interval/intervalCode alias + enum values
 * - Dirty tracking (update() PATCHes only changed fields)
 *
 * NOTE: This script CREATES and DELETES real records in your Ninety account.
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Jcolombo\NinetyApiPhp\Entity\Resource\Issue;
use Jcolombo\NinetyApiPhp\Entity\Resource\Todo;
use Jcolombo\NinetyApiPhp\Enum\IntervalCode;
use Jcolombo\NinetyApiPhp\Ninety;

$ninety = Ninety::connect(getenv('NINETY_ACCESS_TOKEN') ?: 'your-personal-access-token');

// ── To-Do lifecycle ──────────────────────────────────────────────────────

// 1. Create — POST /todos (201). Only `title` is required; omit teamId for a
//    personal To-Do. Create dueDate uses YYYY-MM-DD per the API docs.
$todo = Todo::new($ninety)
    ->set('title', 'SDK example: follow up with vendor')
    ->set('description', 'Created by ninety-api-php examples/02-crud.php')
    ->set('dueDate', date('Y-m-d', strtotime('+7 days')))
    ->create();
echo "Created To-Do {$todo->id()}: {$todo->title}\n";

// 2. Fetch it back — GET /todos/{id}
$fetched = Todo::new($ninety)->fetch($todo->id());
echo "Fetched: {$fetched->title} (due {$fetched->dueDate})\n";

// 3. Update — PATCH /todos/{id}. Only the dirty fields are sent.
$fetched->set('completed', true);
echo 'Dirty fields: ' . implode(', ', $fetched->getDirty()) . "\n";
$fetched->update();
echo "Marked complete.\n";

// 4. Delete — DELETE /todos/{id} (204, empty body)
$deleted = $fetched->delete();
echo 'Deleted: ' . ($deleted ? 'yes' : 'no') . "\n\n";

// ── Issue lifecycle (interval alias + enums) ─────────────────────────────

// Issues require a teamId — grab one from GET /teams.
$team = $ninety->teams()->fetch()->first();
if ($team === null) {
    echo "No teams visible to this token — skipping Issue demo.\n";
    exit(0);
}

// The create/update DTO field is `interval`, the response field is
// `intervalCode`. Set either name — the SDK stores the canonical prop and
// sends the right wire field automatically. Enums or raw strings both work.
$issue = Issue::new($ninety)
    ->set('title', 'SDK example: investigate churn spike')
    ->set('teamId', $team->id)
    ->set('interval', IntervalCode::SHORT_TERM)   // alias for intervalCode
    ->create();
echo "Created Issue {$issue->id()} (intervalCode: {$issue->intervalCode?->value})\n";

$issue->set('priority', 1)->update();
echo "Updated priority.\n";

$issue->delete();
echo "Deleted Issue.\n";

Ninety::disconnect();
