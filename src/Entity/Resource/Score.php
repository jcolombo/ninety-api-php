<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity\Resource;

use Jcolombo\NinetyApiPhp\Entity\AbstractResource;

/**
 * A Scorecard Score value object — one KPI (Measurable) score for one period.
 *
 * Scores have NO standalone endpoints: they are upserted/deleted through
 * their parent KPI ({@see Kpi::putScore()} / {@see Kpi::deleteScore()}, keyed
 * by periodStartDate). All direct CRUD verbs are guarded. This class exists
 * to type the ScoreResponseDTO returned by the upsert.
 */
class Score extends AbstractResource
{
    public const LABEL = 'Score';
    public const API_PATH = 'scorecard/kpis/{kpiId}/scores';
    public const ID_FIELD = 'id';
    public const SUPPORTS = [];
    public const REQUIRED_CREATE = [];
    public const READONLY = ['id', 'value', 'periodStartDate'];
    public const CREATEONLY = [];
    public const PROP_TYPES = [
        'id' => 'objectId',
        'value' => 'decimal',
        'periodStartDate' => 'datetime',
    ];
}
