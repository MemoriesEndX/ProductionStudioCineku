<?php

namespace App\Enums;

enum CalendarEventCategory: string
{
    case MEETING = 'meeting';
    case CASTING = 'casting';
    case REHEARSAL = 'rehearsal';
    case SCOUTING = 'scouting';
    case EQUIPMENT = 'equipment';
    case PRODUCTION = 'production';
    case REVIEW = 'review';
    case DELIVERY = 'delivery';
    case OTHER = 'other';
}
