<?php

namespace App\Enums;

/**
 * How a rule compares its pattern with the text. `Empty` takes no pattern: it matches items that lack the text.
 */
enum RuleOperator: string
{
    case Contains = 'contains';
    case Equals = 'equals';
    case Empty = 'empty';
}
