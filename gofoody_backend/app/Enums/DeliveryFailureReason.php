<?php

namespace App\Enums;

enum DeliveryFailureReason: string
{
    use HasLabel;

    case CustomerUnreachable = 'customer_unreachable';
    case CustomerAbsent = 'customer_absent';
    case WrongAddress = 'wrong_address';
    case CustomerRefused = 'customer_refused';
    case VehicleIssue = 'vehicle_issue';
    case Other = 'other';
}
