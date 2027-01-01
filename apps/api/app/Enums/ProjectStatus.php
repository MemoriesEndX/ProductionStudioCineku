<?php

namespace App\Enums;

enum ProjectStatus: string
{
    case DRAFT = 'draft';
    case ACTIVE = 'active';
    case ON_HOLD = 'on_hold';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';
    case ARCHIVED = 'archived';

    /**
     * Allowed operational status transitions (excluding archive/restore which have dedicated endpoints).
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::DRAFT => [self::ACTIVE, self::ON_HOLD, self::CANCELLED],
            self::ACTIVE => [self::ON_HOLD, self::COMPLETED, self::CANCELLED],
            self::ON_HOLD => [self::ACTIVE, self::COMPLETED, self::CANCELLED],
            self::COMPLETED => [self::ACTIVE],
            self::CANCELLED => [self::DRAFT, self::ACTIVE],
            self::ARCHIVED => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isSensitiveTransition(self $next): bool
    {
        return $next === self::CANCELLED || $this === self::COMPLETED || $this === self::CANCELLED;
    }
}
