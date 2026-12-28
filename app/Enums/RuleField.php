<?php

namespace App\Enums;

/** What a rule pattern is compared with: the partner name (its key when the name is empty), the description, or either. */
enum RuleField: string
{
    case Counterparty = 'counterparty';
    case Description = 'description';
    case Any = 'any';
}
