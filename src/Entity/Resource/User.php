<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Entity\Resource;

use Jcolombo\NinetyApiPhp\Entity\AbstractResource;

/**
 * A User — read-only profile data.
 *
 * The Ninety API exposes exactly ONE Users endpoint:
 *   GET /users/{id} → UserResponseDTO {id, primaryEmail, firstName, lastName}
 *
 * There is no list, create, update, or delete — SUPPORTS is fetch-only, so
 * any other CRUD call dispatches a FATAL error and never hits the network.
 */
class User extends AbstractResource
{
    public const LABEL = 'User';
    public const API_PATH = 'users';
    public const ID_FIELD = 'id';
    public const SUPPORTS = ['fetch'];
    public const REQUIRED_CREATE = [];
    public const READONLY = ['primaryEmail', 'firstName', 'lastName'];
    public const CREATEONLY = [];
    public const PROP_TYPES = [
        'id' => 'objectId',
        'primaryEmail' => 'text',
        'firstName' => 'text',
        'lastName' => 'text',
    ];
}
