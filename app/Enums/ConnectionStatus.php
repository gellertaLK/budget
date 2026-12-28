<?php

namespace App\Enums;

enum ConnectionStatus: string
{
    case Active = 'active';
    case Expired = 'expired';
    case Revoked = 'revoked';
}
