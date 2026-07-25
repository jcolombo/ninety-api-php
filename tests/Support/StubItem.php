<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Support;

use Jcolombo\NinetyApiPhp\Entity\AbstractResource;

/**
 * Test resource using the plain `id` identifier style (Issues / To-Dos / Teams).
 */
class StubItem extends AbstractResource
{
    public const LABEL = 'Item';
    public const API_PATH = 'items';
    public const REQUIRED_CREATE = ['name'];
    public const PROP_TYPES = [
        'id' => 'objectId',
        'name' => 'text',
        'teamId' => 'objectId',
        'completed' => 'boolean',
    ];
}
