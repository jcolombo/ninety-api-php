<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Support;

use Jcolombo\NinetyApiPhp\Entity\AbstractResource;
use Jcolombo\NinetyApiPhp\Enum\RockStatusCode;

/**
 * Test resource using the `_id` identifier style (Rocks / Milestones / KPIs)
 * with an enum-typed property.
 */
class StubWidget extends AbstractResource
{
    public const LABEL = 'Widget';
    public const API_PATH = 'widgets';
    public const ID_FIELD = '_id';
    public const REQUIRED_CREATE = ['title'];
    public const READONLY = ['createdDate'];
    public const CREATEONLY = ['seedValue'];
    public const PROP_TYPES = [
        '_id' => 'objectId',
        'title' => 'text',
        'count' => 'integer',
        'archived' => 'boolean',
        'statusCode' => 'enum:' . RockStatusCode::class,
        'createdDate' => 'date',
        'seedValue' => 'text',
        'teamId' => 'objectId',
    ];
}
