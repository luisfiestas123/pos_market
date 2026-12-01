<?php

namespace App\Enums;

enum SunatStatus: string
{
    case NotApplicable = 'not_applicable';
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Error = 'error';
}
