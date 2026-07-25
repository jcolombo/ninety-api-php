<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity\Resource;

use Jcolombo\NinetyApiPhp\Entity\AbstractResource;
use Jcolombo\NinetyApiPhp\Enum\IntervalCode;

/**
 * An Issue — Ninety's short/long-term discussion item.
 *
 * API surface (all supported):
 *   POST   /issues/query   → query via {@see \Jcolombo\NinetyApiPhp\Entity\Collection\IssueCollection}
 *   POST   /issues         (201 → IssueResponseDTO)
 *   GET    /issues/{issueId}
 *   PATCH  /issues/{issueId}
 *   DELETE /issues/{issueId} (204, empty body)
 *
 * Field asymmetry (per swagger): create/update DTOs send the classification
 * as `interval`, while responses (and the query filter) call it
 * `intervalCode`. The SDK stores the canonical `intervalCode` prop, accepts
 * `interval` as a set/get alias, and renames it to `interval` on the wire.
 *
 * `completed` appears only in the update DTO (UPDATEONLY) — it is never sent
 * in create payloads.
 */
class Issue extends AbstractResource
{
    public const LABEL = 'Issue';
    public const API_PATH = 'issues';
    public const ID_FIELD = 'id';
    public const REQUIRED_CREATE = ['title', 'teamId'];
    public const READONLY = [
        'userId', 'companyId', 'archived', 'archivedDate',
        'completedDate', 'createdBy', 'deleted', 'createdDate',
    ];
    public const CREATEONLY = [];
    public const UPDATEONLY = ['completed'];
    public const PROP_ALIASES = ['interval' => 'intervalCode'];
    public const OUTBOUND_ALIASES = ['intervalCode' => 'interval'];
    public const PROP_TYPES = [
        'id' => 'objectId',
        'userId' => 'objectId',
        'teamId' => 'objectId',
        'companyId' => 'objectId',
        'archived' => 'boolean',
        'archivedDate' => 'datetime',
        'completed' => 'boolean',
        'completedDate' => 'datetime',
        'createdBy' => 'text',
        'deleted' => 'boolean',
        'description' => 'html',
        'intervalCode' => 'enum:' . IntervalCode::class,
        'priority' => 'integer',
        'title' => 'text',
        'createdDate' => 'datetime',
    ];
}
