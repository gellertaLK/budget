<?php

namespace App\Enums;

enum DefaultBeneficiary: string
{
    case Shared = 'shared';
    case Payer = 'payer';
}
