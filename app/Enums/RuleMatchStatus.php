<?php

namespace App\Enums;

/** How an item a rule matches is categorized, seen from that rule. */
enum RuleMatchStatus: string
{
    case Split = 'split';
    case Transfer = 'transfer';
    case Manual = 'manual';
    case OtherRule = 'other_rule';
    case NoEffect = 'no_effect';
    case ThisRule = 'this_rule';
}
