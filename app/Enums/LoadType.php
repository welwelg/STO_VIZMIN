<?php

namespace App\Enums;

/**
 * The first STO on a trip is primary. Later ones are co-loaded.
 */
enum LoadType: string
{
    case Primary = 'PRIMARY';
    case CoLoad = 'CO_LOAD';
}
