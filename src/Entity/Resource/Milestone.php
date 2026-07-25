<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity\Resource;

use Jcolombo\NinetyApiPhp\Entity\AbstractResource;

/**
 * A Milestone — a checkpoint attached to a Rock.
 *
 * API surface (create/get/patch ONLY — per swagger the Milestones domain has
 * **no delete and no query/list endpoint**):
 *   POST   /milestones        (201 → MilestoneResponseDTO)
 *   GET    /milestones/{id}
 *   PATCH  /milestones/{id}
 *
 * delete() dispatches a FATAL unsupported-operation error and never hits the
 * network. To find Milestones, query their parent Rocks (the Rock response
 * embeds `milestones`, see {@see Rock::milestones()}).
 *
 * Notes (per swagger):
 *  - Milestones use `_id` as their identifier field (Mongo ObjectId string).
 *  - `rockId`, `teamId`, `toDoId`, and `userOrdinal` exist only in the create
 *    DTO (a Milestone cannot be moved to another Rock/Team via PATCH) — they
 *    are CREATEONLY and excluded from update payloads.
 *  - `ownedByUserId` and `followers` exist only in the update DTO
 *    (UPDATEONLY — never sent on create); the API derives the owner from
 *    the JWT on create.
 *  - `completedDate` is required when setting `isDone` to true.
 */
class Milestone extends AbstractResource
{
    public const LABEL = 'Milestone';
    public const API_PATH = 'milestones';
    public const ID_FIELD = '_id';
    public const SUPPORTS = ['fetch', 'create', 'update'];
    public const REQUIRED_CREATE = ['rockId', 'title', 'dueDate', 'teamId'];
    public const READONLY = [
        'companyId', 'isDeleted', 'createdBy', 'createdDate', 'updatedAt',
    ];
    public const CREATEONLY = ['rockId', 'teamId', 'toDoId', 'userOrdinal'];
    public const UPDATEONLY = ['ownedByUserId', 'followers'];
    public const PROP_TYPES = [
        '_id' => 'objectId',
        'companyId' => 'objectId',
        'rockId' => 'objectId',
        'teamId' => 'objectId',
        'ownedByUserId' => 'objectId',
        'title' => 'text',
        'description' => 'text',
        'dueDate' => 'datetime',
        'isDone' => 'boolean',
        'isDeleted' => 'boolean',
        'completedDate' => 'datetime',
        'userOrdinal' => 'integer',
        'followers' => 'collection:users',
        'createdBy' => 'objectId',
        'createdDate' => 'datetime',
        'updatedAt' => 'datetime',
        'toDoId' => 'objectId',
    ];
}
