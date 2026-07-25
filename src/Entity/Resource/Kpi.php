<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity\Resource;

use Jcolombo\NinetyApiPhp\Entity\AbstractResource;
use Jcolombo\NinetyApiPhp\Enum\KpiCurrency;
use Jcolombo\NinetyApiPhp\Enum\KpiType;
use Jcolombo\NinetyApiPhp\Enum\KpiUnit;
use Jcolombo\NinetyApiPhp\Enum\PeriodInterval;
use Jcolombo\NinetyApiPhp\Request;
use Jcolombo\NinetyApiPhp\Utility\Error;
use Jcolombo\NinetyApiPhp\Utility\ErrorSeverity;
use Jcolombo\NinetyApiPhp\Utility\HttpMethod;

/**
 * A Scorecard KPI (Ninety calls these "Measurables").
 *
 * API surface (per swagger the Scorecard domain is query + score/note upserts;
 * there is NO single-get, create, patch, or delete for the KPI itself — those
 * verbs are guarded and never hit the network):
 *   POST   /scorecard/kpis/query                              → query via
 *          {@see \Jcolombo\NinetyApiPhp\Entity\Collection\KpiCollection}
 *          (PaginatedKpiResponseDTO {currentPage, items[], itemsCount,
 *          totalCount, totalPages})
 *   POST   /scorecard/kpis/{kpiId}/scores                     → {@see putScore()}
 *          (upsert keyed by periodStartDate; 200 → ScoreResponseDTO)
 *   DELETE /scorecard/kpis/{kpiId}/scores/{periodStartDate}   → {@see deleteScore()} (204)
 *   POST   /scorecard/kpis/{kpiId}/notes                      → {@see putNote()}
 *          (upsert keyed by periodStartDate; 200 → NoteResponseDTO)
 *   DELETE /scorecard/kpis/{kpiId}/notes/{periodStartDate}    → {@see deleteNote()} (204)
 *
 * Notes (per swagger):
 *  - KPIs use `_id` as their identifier field (Mongo ObjectId string).
 *  - Scores and Notes are per-period upserts: posting to an existing
 *    periodStartDate overwrites that period's value.
 *  - `currency` only applies when unit is dollar/euro/pound.
 *
 * Work with a KPI from query results, or target a known Id directly:
 *
 *   (new Kpi($ninety))->forId('64d6a32564d6a32564d6a325')
 *       ->putScore(100, '2024-01-01T00:00:00.000Z');
 */
class Kpi extends AbstractResource
{
    public const LABEL = 'KPI';
    public const API_PATH = 'scorecard/kpis';
    public const ID_FIELD = '_id';
    public const SUPPORTS = [];
    public const REQUIRED_CREATE = [];
    public const READONLY = [
        'currency', 'defaultGoal', 'periodInterval', 'title', 'unit', 'userId',
        'userFullName', 'type', 'attachmentCount', 'isSmart', 'isUsedInFormula',
        'lastScoreUpdatedAt', 'teams', 'scorecards',
    ];
    public const CREATEONLY = [];
    public const PROP_TYPES = [
        '_id' => 'objectId',
        'currency' => 'enum:' . KpiCurrency::class,
        'defaultGoal' => 'mixed',
        'periodInterval' => 'enum:' . PeriodInterval::class,
        'title' => 'text',
        'unit' => 'enum:' . KpiUnit::class,
        'userId' => 'objectId',
        'userFullName' => 'text',
        'type' => 'enum:' . KpiType::class,
        'attachmentCount' => 'integer',
        'isSmart' => 'boolean',
        'isUsedInFormula' => 'boolean',
        'lastScoreUpdatedAt' => 'datetime',
        'teams' => 'mixed',
        'scorecards' => 'mixed',
    ];

    /**
     * Point this entity at a known KPI Id without a query round-trip, so the
     * score/note sub-resource methods can be used directly.
     */
    public function forId(string $kpiId): static
    {
        $this->hydrate([static::ID_FIELD => $kpiId]);
        return $this;
    }

    // ── Score sub-resource (upsert keyed by periodStartDate) ────────────

    /**
     * Create OR update this KPI's score for a period —
     * POST /scorecard/kpis/{kpiId}/scores (200 → ScoreResponseDTO).
     * If a score already exists for that period, it is overwritten.
     */
    public function putScore(float|int $value, \DateTimeInterface|string $periodStartDate): ?Score
    {
        $kpiId = $this->requireId('putScore');
        if ($kpiId === null) {
            return null;
        }

        $response = Request::custom(
            $this->connection,
            HttpMethod::POST,
            static::API_PATH . '/' . rawurlencode($kpiId) . '/scores',
            [
                'value' => $value,
                'periodStartDate' => self::formatPeriod($periodStartDate),
            ]
        );

        if (!$response->success) {
            return null;
        }

        $score = new Score($this->connection);
        $score->hydrate($response->body ?? []);
        return $score;
    }

    /**
     * Delete this KPI's score for a period —
     * DELETE /scorecard/kpis/{kpiId}/scores/{periodStartDate} (204).
     */
    public function deleteScore(\DateTimeInterface|string $periodStartDate): bool
    {
        return $this->deleteSubResource('scores', $periodStartDate, 'deleteScore');
    }

    // ── Note sub-resource (upsert keyed by periodStartDate) ─────────────

    /**
     * Create OR update this KPI's note for a period —
     * POST /scorecard/kpis/{kpiId}/notes (200 → NoteResponseDTO).
     * If a note already exists for that period, it is overwritten.
     */
    public function putNote(string $note, \DateTimeInterface|string $periodStartDate): ?Note
    {
        $kpiId = $this->requireId('putNote');
        if ($kpiId === null) {
            return null;
        }

        $response = Request::custom(
            $this->connection,
            HttpMethod::POST,
            static::API_PATH . '/' . rawurlencode($kpiId) . '/notes',
            [
                'note' => $note,
                'periodStartDate' => self::formatPeriod($periodStartDate),
            ]
        );

        if (!$response->success) {
            return null;
        }

        $noteEntity = new Note($this->connection);
        $noteEntity->hydrate($response->body ?? []);
        return $noteEntity;
    }

    /**
     * Delete this KPI's note for a period —
     * DELETE /scorecard/kpis/{kpiId}/notes/{periodStartDate} (204).
     */
    public function deleteNote(\DateTimeInterface|string $periodStartDate): bool
    {
        return $this->deleteSubResource('notes', $periodStartDate, 'deleteNote');
    }

    // ── Internals ────────────────────────────────────────────────────────

    private function deleteSubResource(
        string $subPath,
        \DateTimeInterface|string $periodStartDate,
        string $operation
    ): bool {
        $kpiId = $this->requireId($operation);
        if ($kpiId === null) {
            return false;
        }

        $response = Request::custom(
            $this->connection,
            HttpMethod::DELETE,
            static::API_PATH . '/' . rawurlencode($kpiId) . '/' . $subPath . '/'
                . rawurlencode(self::formatPeriod($periodStartDate))
        );

        return $response->success;
    }

    private function requireId(string $operation): ?string
    {
        if (!$this->guardConnected($operation)) {
            return null;
        }
        if ($this->id !== null) {
            return $this->id;
        }
        Error::handle(
            ErrorSeverity::WARN,
            static::LABEL . " {$operation}: no KPI Id set (query first, or use forId())"
        );
        return null;
    }

    /**
     * Normalize a period start date for the wire: DateTimeInterface values
     * become millisecond-precision UTC ISO 8601 (the format Ninety documents,
     * e.g. `2024-01-01T00:00:00.000Z`); strings pass through untouched.
     */
    private static function formatPeriod(\DateTimeInterface|string $periodStartDate): string
    {
        if ($periodStartDate instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($periodStartDate)
                ->setTimezone(new \DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s.v\Z');
        }
        return $periodStartDate;
    }
}
