<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity\Resource;

use Jcolombo\NinetyApiPhp\Entity\AbstractResource;

/**
 * A To-Do — Ninety's personal or team task item.
 *
 * API surface (all supported):
 *   POST   /todos/query  → query via {@see \Jcolombo\NinetyApiPhp\Entity\Collection\TodoCollection}
 *                          (bare JSON array response — no pagination envelope)
 *   POST   /todos        (201 → TodoResponseDTO)
 *   GET    /todos/{id}
 *   PATCH  /todos/{id}
 *   DELETE /todos/{id}   (204, empty body)
 *
 * Notes (per swagger):
 *  - Create `dueDate` documents `YYYY-MM-DD`; update/response use ISO 8601.
 *    The SDK passes date strings through untouched — send what the endpoint
 *    expects.
 *  - Omit `teamId` (or send an empty string) on create for a personal To-Do.
 *  - `completed` / `archived` appear only in the update DTO (UPDATEONLY) —
 *    they are never sent in create payloads.
 *  - `repeat` is accepted by create/update (e.g. `weekly`, `monthly`) but is
 *    not echoed back in the response DTO.
 */
class Todo extends AbstractResource
{
    public const LABEL = 'To-Do';
    public const API_PATH = 'todos';
    public const ID_FIELD = 'id';
    public const REQUIRED_CREATE = ['title'];
    public const READONLY = [
        'isPersonal', 'teamName', 'companyId', 'createdDate', 'updatedDate',
    ];
    public const CREATEONLY = [];
    public const UPDATEONLY = ['completed', 'archived'];
    public const PROP_TYPES = [
        'id' => 'objectId',
        'title' => 'text',
        'description' => 'text',
        'dueDate' => 'date',
        'isPersonal' => 'boolean',
        'completed' => 'boolean',
        'archived' => 'boolean',
        'teamId' => 'objectId',
        'teamName' => 'text',
        'userId' => 'objectId',
        'companyId' => 'objectId',
        'repeat' => 'text',
        'createdDate' => 'datetime',
        'updatedDate' => 'datetime',
    ];
}
