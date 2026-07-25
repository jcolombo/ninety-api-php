<?php

/**
 * Example 05: Scorecard (KPIs / Measurables)
 *
 * Demonstrates:
 * - Querying KPIs (paginated envelope with currentPage/totalPages)
 * - Score & Note per-period upserts (putScore/putNote overwrite existing periods)
 * - Deleting a period's score/note
 * - Targeting a known KPI Id directly via forId()
 *
 * NOTE: putScore()/putNote() WRITE real scorecard data for the chosen period.
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Jcolombo\NinetyApiPhp\Entity\Resource\Kpi;
use Jcolombo\NinetyApiPhp\Enum\KpiSortField;
use Jcolombo\NinetyApiPhp\Enum\PeriodInterval;
use Jcolombo\NinetyApiPhp\Enum\SortDirection;
use Jcolombo\NinetyApiPhp\Ninety;

$ninety = Ninety::connect(getenv('NINETY_ACCESS_TOKEN') ?: 'your-personal-access-token');

// ── Query KPIs ───────────────────────────────────────────────────────────
// POST /scorecard/kpis/query → {currentPage, items[], itemsCount, totalCount,
// totalPages}. Useful filters: periodInterval, searchOwner, searchTitle,
// unassignedOnly, userIds[], excludeKpiIds[].

$kpis = $ninety->kpis()
    ->where('periodInterval', PeriodInterval::WEEKLY)
    ->sort(KpiSortField::TITLE, SortDirection::ASC)
    ->limit(0, 25)
    ->fetch();

echo "Weekly KPIs: " . count($kpis) . " / {$kpis->totalCount()} total\n";
foreach ($kpis as $kpi) {
    echo "  - {$kpi->title} ({$kpi->unit?->value}, owner: {$kpi->userFullName})\n";
}

// The KPI itself is read-only via the public API: no create/get/patch/delete.
// Scores and Notes are managed as per-period sub-resources under a KPI.

$kpi = $kpis->first();
if ($kpi === null) {
    echo "No KPIs found — stopping.\n";
    exit(0);
}

// ── Scores: upsert keyed by periodStartDate ──────────────────────────────
// POST /scorecard/kpis/{kpiId}/scores (200). Posting an existing period
// OVERWRITES it — there is no separate update call. DateTimeInterface values
// are normalized to millisecond-precision UTC ISO 8601.

$period = new DateTimeImmutable('monday this week', new DateTimeZone('UTC'));

$score = $kpi->putScore(142.5, $period);
echo "\nScore upserted: {$score?->value} @ {$period->format('Y-m-d')}\n";

// Delete that period's score — DELETE …/scores/{periodStartDate} (204)
$removed = $kpi->deleteScore($period);
echo 'Score deleted: ' . ($removed ? 'yes' : 'no') . "\n";

// ── Notes: same upsert pattern ───────────────────────────────────────────
$note = $kpi->putNote('Spike driven by the trade-show campaign.', $period);
echo "Note upserted: \"{$note?->note}\"\n";
$kpi->deleteNote($period);
echo "Note deleted.\n";

// ── Known Id shortcut ────────────────────────────────────────────────────
// Skip the query round-trip when you already know the Measurable's _id:
$kpiId = getenv('NINETY_KPI_ID') ?: null;
if ($kpiId !== null) {
    Kpi::new($ninety)->forId($kpiId)->putScore(100, '2026-01-05T00:00:00.000Z');
    echo "Direct forId() upsert sent.\n";
}

Ninety::disconnect();
