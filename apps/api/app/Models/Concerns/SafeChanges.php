<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;

trait SafeChanges
{
    private const VALUE_KEYS = [
        'status' => true,
        'lifecycle_stage' => true,
        'title' => true,
        'visibility' => true,
        'responsibility' => true,
    ];

    private const METADATA_KEYS = [
        'status' => true,
        'lifecycle_stage' => true,
        'reason' => true,
        'count' => true,
        'entity_title' => true,
    ];

    private function filteredJson(array $allowed): Attribute
    {
        return Attribute::make(
            get: fn ($raw) => json_decode($raw, true, flags: JSON_THROW_ON_ERROR),
            set: fn (array $data) => json_encode((object) array_intersect_key($data, $allowed), JSON_THROW_ON_ERROR),
        );
    }

    protected function previousValues(): Attribute
    {
        return $this->filteredJson(self::VALUE_KEYS);
    }

    protected function newValues(): Attribute
    {
        return $this->filteredJson(self::VALUE_KEYS);
    }

    protected function metadata(): Attribute
    {
        return $this->filteredJson(self::METADATA_KEYS);
    }
}
