<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class AccountResource extends JsonResource
{
    public function toArray($request): array
    {
        return $this->resource->only(['id', 'name', 'email']) + ['verified' => $this->resource->hasVerifiedEmail(), 'profile' => $this->profile?->only(['bio', 'display_name', 'locale', 'timezone']), 'workspace_id' => $request->session()->get('workspace')];
    }
}
