<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity\Resource;

use Jcolombo\NinetyApiPhp\Entity\AbstractResource;

/**
 * A Scorecard Note value object — one KPI (Measurable) note for one period.
 *
 * Notes have NO standalone endpoints: they are upserted/deleted through
 * their parent KPI ({@see Kpi::putNote()} / {@see Kpi::deleteNote()}, keyed
 * by periodStartDate). All direct CRUD verbs are guarded. This class exists
 * to type the NoteResponseDTO returned by the upsert.
 */
class Note extends AbstractResource
{
    public const LABEL = 'Note';
    public const API_PATH = 'scorecard/kpis/{kpiId}/notes';
    public const ID_FIELD = 'id';
    public const SUPPORTS = [];
    public const REQUIRED_CREATE = [];
    public const READONLY = ['id', 'note', 'periodStartDate'];
    public const CREATEONLY = [];
    public const PROP_TYPES = [
        'id' => 'objectId',
        'note' => 'text',
        'periodStartDate' => 'datetime',
    ];
}
