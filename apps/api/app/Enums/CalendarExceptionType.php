<?php

namespace App\Enums;

enum CalendarExceptionType: string
{
    case HOLIDAY = 'holiday';
    case WORKING_DAY = 'working_day';
}
