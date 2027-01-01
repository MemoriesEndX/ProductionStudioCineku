<?php

namespace App\Http\Resources\Crew;

use App\Services\TenantContext;
use Illuminate\Http\Resources\Json\JsonResource;

class CrewContractResource extends JsonResource
{
    public function toArray($request): array
    {
        $context = app(TenantContext::class);
        $canViewRates = in_array('crew.rates.view', $context->permissions($context->member), true);

        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'crew_assignment_id' => $this->crew_assignment_id,
            'reference_number' => $this->reference_number,
            'title' => $this->title,
            'status' => $this->status?->value ?? $this->status,
            'effective_date' => $this->effective_date?->toDateString(),
            'expiration_date' => $this->expiration_date?->toDateString(),
            'signed_date' => $this->signed_date?->toDateString(),
            'agreed_amount' => $this->when($canViewRates, $this->agreed_amount !== null ? (string) $this->agreed_amount : null),
            'currency' => $this->when($canViewRates, $this->currency),
            'rate_unit' => $this->when($canViewRates, $this->rate_unit?->value ?? $this->rate_unit),
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
