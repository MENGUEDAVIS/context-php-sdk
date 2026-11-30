<?php

declare(strict_types=1);

namespace ContextDev\People\PersonSearchParams;

/**
 * Search with exact filters. Every result matches all of them.
 */
enum Type: string
{
    case EXPLICIT = 'explicit';
}
