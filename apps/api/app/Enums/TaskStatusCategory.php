<?php

namespace App\Enums;

enum TaskStatusCategory: string
{
    case NOT_STARTED = 'not_started';
    case ACTIVE = 'active';
    case REVIEW = 'review';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';
}
