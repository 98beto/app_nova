<?php

namespace App\Enums;

enum PaymentPurpose: string
{
    case DeveloperActivation = 'developer_activation';
    case ApplicationPurchase = 'application_purchase';
}
