<?php

namespace App\Http\Requests\Projects;

use App\Enums\PhaseCode;
use App\Enums\ProjectStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::in([
                ProjectStatus::DRAFT->value,
                ProjectStatus::ACTIVE->value,
                ProjectStatus::ON_HOLD->value,
                ProjectStatus::COMPLETED->value,
                ProjectStatus::CANCELLED->value,
            ])],
            'lifecycle_stage' => ['nullable', 'string', Rule::enum(PhaseCode::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
