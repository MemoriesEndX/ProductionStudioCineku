<?php

namespace App\Http\Requests\Projects;

use App\Enums\MilestoneStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectMilestoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'min:2', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'production_phase_id' => ['nullable', 'uuid'],
            'assigned_project_member_id' => ['nullable', 'uuid'],
            'status' => ['sometimes', 'required', 'string', Rule::enum(MilestoneStatus::class)],
        ];
    }
}
