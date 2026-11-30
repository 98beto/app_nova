<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Created = 'created';
    case Approved = 'approved';
    case Completed = 'completed';
    case Failed = 'failed';
    case Denied = 'denied';
    case Refunded = 'refunded';
}
