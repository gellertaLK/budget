<?php

namespace App\Enums;

enum TransactionSource: string
{
    case Bank = 'bank';
    case File = 'file';
}
