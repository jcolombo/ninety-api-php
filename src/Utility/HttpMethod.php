<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Utility;

/**
 * HTTP verbs used by the Ninety.io public API.
 *
 * Ninety uses PATCH (not PUT) for updates; PUT is retained for
 * forward-compatibility with the raw request escape hatches.
 */
enum HttpMethod: string
{
    case GET = 'GET';
    case POST = 'POST';
    case PUT = 'PUT';
    case PATCH = 'PATCH';
    case DELETE = 'DELETE';
}
