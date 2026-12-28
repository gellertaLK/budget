<?php

namespace App\Enums;

/** A debit has a negative `amount_minor`, everything else is a credit. */
enum Direction: string
{
    case Debit = 'debit';
    case Credit = 'credit';
}
