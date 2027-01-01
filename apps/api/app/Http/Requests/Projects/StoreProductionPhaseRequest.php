<?php

namespace App\Http\Requests\Projects;

use App\Enums\PhaseStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductionPhaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'status' => ['nullable', 'string', Rule::enum(PhaseStatus::class)],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'actual_start_date' => ['nullable', 'date_format:Y-m-d'],
            'actual_end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:actual_start_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
