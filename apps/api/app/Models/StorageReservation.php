<?php

namespace App\Models;

class StorageReservation extends WorkspaceModel
{
    protected $table = 'storage_reservations';

    protected function casts(): array
    {
        return [
            'reserved_bytes' => 'integer',
            'settled_at' => 'datetime',
        ];
    }
}
