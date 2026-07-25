<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Enum;

/**
 * Issue classification interval.
 *
 * Asymmetry to be aware of: Issue create/update payloads send this as the
 * `interval` field, while Issue responses (and the query filter) use
 * `intervalCode`.
 */
enum IntervalCode: string
{
    use ResolvesValue;

    case SHORT_TERM = 'SHORT_TERM';
    case LONG_TERM = 'LONG_TERM';
}
