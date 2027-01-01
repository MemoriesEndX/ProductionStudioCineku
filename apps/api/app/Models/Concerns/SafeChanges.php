<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;

trait SafeChanges
{
    private function statusOnly(): Attribute
    {
        return Attribute::make(get: fn ($raw) => json_decode($raw, true, flags: JSON_THROW_ON_ERROR),
            set: fn (array $data) => json_encode((object) array_intersect_key($data, ['status' => true]), JSON_THROW_ON_ERROR));
    }

    protected function previousValues(): Attribute
    {
        return $this->statusOnly();
    }

    protected function newValues(): Attribute
    {
        return $this->statusOnly();
    }

    protected function metadata(): Attribute
    {
        return $this->statusOnly();
    }
}
