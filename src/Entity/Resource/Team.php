<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity\Resource;

use Jcolombo\NinetyApiPhp\Entity\AbstractResource;

/**
 * A Team — `{id, name}` only.
 *
 * The Ninety API exposes exactly ONE Teams endpoint:
 *   GET /teams → bare JSON array of TeamResponseDTO
 *
 * List via {@see \Jcolombo\NinetyApiPhp\Entity\Collection\TeamCollection}
 * (`$ninety->teams()->fetch()`). There is no single-get, create, update, or
 * delete — SUPPORTS is empty, so every CRUD call on this resource dispatches
 * a FATAL error and never hits the network.
 */
class Team extends AbstractResource
{
    public const LABEL = 'Team';
    public const API_PATH = 'teams';
    public const ID_FIELD = 'id';
    public const SUPPORTS = [];
    public const REQUIRED_CREATE = [];
    public const READONLY = ['name'];
    public const CREATEONLY = [];
    public const PROP_TYPES = [
        'id' => 'objectId',
        'name' => 'text',
    ];
}
