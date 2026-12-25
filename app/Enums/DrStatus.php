<?php

namespace App\Enums;

/**
 * Whether SAP has given the DR its number yet.
 */
enum DrStatus: string
{
    case ToFollow = 'TO_FOLLOW';
    case Available = 'AVAILABLE';
}
