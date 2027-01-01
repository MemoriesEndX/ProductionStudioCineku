<?php

namespace App\Http\Resources;

use App\Services\TenantContext;
use Illuminate\Http\Resources\Json\JsonResource;

class MemberResource extends JsonResource
{
    public function toArray($request): array
    {
        $c = app(TenantContext::class);

        return ['id' => $this->id, 'name' => $this->user->name, 'owner' => $this->user_id === $c->workspace->owner_id, 'status' => $this->status, 'manageable' => $c->manageable($this->resource), 'roles' => $this->roles->map->only(['id', 'name', 'code'])];
    }
}
