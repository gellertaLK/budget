<?php

namespace App\Enums;

enum CategorizedBy: string
{
    case Manual = 'manual';
    case Rule = 'rule';
    case Learned = 'learned';
    case Transfer = 'transfer';
}
