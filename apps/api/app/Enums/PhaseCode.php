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

    public function defaultLabel(): string
    {
        return match ($this) {
            self::DEVELOPMENT => 'Development',
            self::PRE_PRODUCTION => 'Pre-production',
            self::PRODUCTION => 'Production',
            self::POST_PRODUCTION => 'Post-production',
            self::DISTRIBUTION => 'Distribution',
            self::COMPLETED => 'Completed',
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return $this !== $next;
    }
}
