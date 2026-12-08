<?php

declare(strict_types=1);

namespace ContextDev\Batch\BatchGetResultsResponse\Data\ScrapedPage\Result\ActionsApplied;

/**
 * `applied`: the requested page state was visibly verified. `failed`: it was not verified. `skipped`: it was not attempted.
 */
enum Status: string
{
    case APPLIED = 'applied';

    case FAILED = 'failed';

    case SKIPPED = 'skipped';
}
