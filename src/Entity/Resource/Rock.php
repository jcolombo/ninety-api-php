<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity\Resource;

use Jcolombo\NinetyApiPhp\Entity\AbstractResource;
use Jcolombo\NinetyApiPhp\Utility\Error;
use Jcolombo\NinetyApiPhp\Utility\ErrorSeverity;
use Jcolombo\NinetyApiPhp\Enum\RockFutureScope;
use Jcolombo\NinetyApiPhp\Enum\RockLevelCode;
use Jcolombo\NinetyApiPhp\Enum\RockQuarter;
use Jcolombo\NinetyApiPhp\Enum\RockStatusCode;

/**
 * A Rock — Ninety's quarterly priority/goal.
 *
 * API surface (all supported):
 *   POST   /rocks/query  → query via {@see \Jcolombo\NinetyApiPhp\Entity\Collection\RockCollection}
 *                          (response is an object keyed by teamId → RockResponseDTO[])
 *   POST   /rocks        (201 → **array** of RockResponseDTO — the SDK hydrates
 *                          from its first element)
 *   GET    /rocks/{id}
 *   PATCH  /rocks/{id}
 *   DELETE /rocks/{id}   (**200 → the soft-deleted RockResponseDTO**, not 204 —
 *                          after delete() the entity re-hydrates with deleted=true)
 *
 * Notes (per swagger):
 *  - Rocks use `_id` as their identifier field (Mongo ObjectId string).
 *  - Create wraps the payload: `{rock: {...CreateRockDataDTO}, addCreatorToFollowersList}`.
 *    Use {@see addCreatorToFollowers()} (or set the `addCreatorToFollowersList`
 *    prop) to control the wrapper flag — it is never sent inside the rock data.
 *  - The owner (`userId`) and `companyId` are derived from the authenticated
 *    user's JWT on create; `userId` can be reassigned via PATCH (UPDATEONLY).
 *  - `archived` appears only in the update DTO (UPDATEONLY) — never sent
 *    on create.
 *  - Responses may embed `milestones` (MilestoneResponseDTO[]) — access them as
 *    typed entities through {@see milestones()}.
 */
class Rock extends AbstractResource
{
    /** @var Rock[] Every Rock returned by the last create() call (201 → array). */
    private array $createdBatch = [];

    public const LABEL = 'Rock';
    public const API_PATH = 'rocks';
    public const ID_FIELD = '_id';
    public const REQUIRED_CREATE = ['teamId', 'title', 'dueDate', 'statusCode', 'levelCode', 'quarter'];
    public const READONLY = [
        'companyId', 'deleted', 'completed', 'originalDueDate', 'createdBy',
        'createdDate', 'updatedAt', 'updatedBy', 'archivedDate', 'completedDate',
        'createdByUserId', 'ordinal', 'userOrdinal', 'planningBoardOrdinal',
        'comments', 'attachments', 'followers', 'dueDateQuarter', 'milestones',
    ];
    public const CREATEONLY = ['addCreatorToFollowersList'];
    public const UPDATEONLY = ['archived', 'userId'];
    public const PROP_TYPES = [
        '_id' => 'objectId',
        'userId' => 'objectId',
        'teamId' => 'objectId',
        'companyId' => 'objectId',
        'title' => 'text',
        'description' => 'text',
        'archived' => 'boolean',
        'deleted' => 'boolean',
        'completed' => 'boolean',
        'dueDate' => 'datetime',
        'originalDueDate' => 'datetime',
        'statusCode' => 'enum:' . RockStatusCode::class,
        'levelCode' => 'enum:' . RockLevelCode::class,
        'quarter' => 'enum:' . RockQuarter::class,
        'futureScope' => 'enum:' . RockFutureScope::class,
        'createdBy' => 'text',
        'createdDate' => 'datetime',
        'updatedAt' => 'datetime',
        'updatedBy' => 'objectId',
        'archivedDate' => 'datetime',
        'completedDate' => 'datetime',
        'createdByUserId' => 'objectId',
        'ordinal' => 'integer',
        'userOrdinal' => 'integer',
        'planningBoardOrdinal' => 'integer',
        'comments' => 'mixed',
        'attachments' => 'mixed',
        'followers' => 'collection:users',
        'additionalTeamIds' => 'collection:teams',
        'rockQuarterYearDueDate' => 'datetime',
        'dueDateQuarter' => 'text',
        'addCreatorToFollowersList' => 'boolean',
        'milestones' => 'mixed',
    ];

    /**
     * Toggle the create wrapper's `addCreatorToFollowersList` flag — when true
     * the authenticated user is added to the new Rock's followers list.
     */
    public function addCreatorToFollowers(bool $add = true): static
    {
        return $this->set('addCreatorToFollowersList', $add);
    }

    /**
     * The Milestones embedded in this Rock's response data, hydrated as
     * {@see Milestone} entities bound to the same connection. Empty array when
     * the response carried none.
     *
     * @return Milestone[]
     */
    public function milestones(): array
    {
        $raw = $this->props['milestones'] ?? [];
        if (!is_array($raw)) {
            return [];
        }

        $milestones = [];
        foreach ($raw as $milestoneData) {
            if (!is_array($milestoneData)) {
                continue;
            }
            $milestone = new Milestone($this->connection);
            $milestone->hydrate($milestoneData);
            $milestones[] = $milestone;
        }
        return $milestones;
    }

    /**
     * Rock create bodies are wrapped: `{rock: {...}, addCreatorToFollowersList}`.
     * The flag rides outside the rock data (default false, per swagger).
     */
    protected function buildCreatePayload(): array
    {
        $data = $this->applyOutboundAliases($this->getWritableData(true));

        $addCreator = (bool) ($data['addCreatorToFollowersList'] ?? false);
        unset($data['addCreatorToFollowersList']);

        return [
            'rock' => $data,
            'addCreatorToFollowersList' => $addCreator,
        ];
    }

    /**
     * Rock create returns an **array** of RockResponseDTO. This entity
     * hydrates from the first element (the created Rock); the full batch is
     * hydrated too and stays accessible via {@see createdRocks()}.
     */
    protected function handleCreateResponse(array $body): void
    {
        $this->createdBatch = [];

        if (!array_is_list($body)) {
            parent::handleCreateResponse($body);
            return;
        }

        $firstRaw = null;
        foreach ($body as $rockData) {
            if (!is_array($rockData)) {
                continue;
            }
            $firstRaw ??= $rockData;
            $rock = new self($this->connection);
            $rock->hydrate($rockData);
            $this->createdBatch[] = $rock;
        }

        if ($firstRaw === null) {
            Error::handle(
                ErrorSeverity::WARN,
                'Rock create: API returned an empty array — no entity data to hydrate'
            );
            return;
        }
        $this->hydrate($firstRaw);
    }

    /**
     * Every Rock returned by the last create() response (201 → array of
     * RockResponseDTO — the API may return more than one).
     *
     * @return Rock[]
     */
    public function createdRocks(): array
    {
        return $this->createdBatch;
    }
}
