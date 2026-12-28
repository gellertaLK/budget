<?php

namespace App\Enums;

/** The „kire ment” a rule sets: shared, the account owner, or a named user. A null rule beneficiary means the category default. */
enum RuleBeneficiary: string
{
    case Shared = 'shared';
    case Payer = 'payer';
    case User = 'user';
}
