<?php

declare(strict_types=1);

namespace ContextDev\People\PersonSearchParams;

enum Seniority: string
{
    case INTERNSHIP = 'internship';

    case ENTRY_LEVEL = 'entry_level';

    case ASSOCIATE = 'associate';

    case MID_SENIOR_LEVEL = 'mid_senior_level';

    case DIRECTOR = 'director';

    case EXECUTIVE = 'executive';
}
