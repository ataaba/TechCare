<?php

namespace App\Domains\Billing\Enums;

enum PaymentMethod: string
{
    case Cash = 'especes';
    case Wave = 'wave';
    case OrangeMoney = 'orange_money';
    case Transfer = 'virement';
}
