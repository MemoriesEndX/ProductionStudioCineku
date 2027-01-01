<?php

namespace App\Enums;

enum RateUnit: string
{
    case HOUR = 'hour';
    case DAY = 'day';
    case WEEK = 'week';
    case PROJECT = 'project';
}
