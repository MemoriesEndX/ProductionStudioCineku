<?php

namespace App\Enums;

enum AvailabilityStatus: string
{
    case AVAILABLE = 'available';
    case TENTATIVE = 'tentative';
    case UNAVAILABLE = 'unavailable';
}
