<?php

namespace App\Enums;

enum PhaseCode: string
{
    case DEVELOPMENT = 'development';
    case PRE_PRODUCTION = 'pre_production';
    case PRODUCTION = 'production';
    case POST_PRODUCTION = 'post_production';
    case DISTRIBUTION = 'distribution';
    case COMPLETED = 'completed';
}
