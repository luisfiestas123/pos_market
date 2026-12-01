<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Card = 'card';
    case Yape = 'yape';
    case Plin = 'plin';
    case Transfer = 'transfer';
    case Other = 'other';
}
