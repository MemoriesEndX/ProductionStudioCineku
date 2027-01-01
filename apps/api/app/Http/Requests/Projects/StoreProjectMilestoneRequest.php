<?php

namespace App\Http\Requests\Projects;

use Illuminate\Foundation\Http\FormRequest;

class StoreProjectMilestoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'production_phase_id' => ['nullable', 'uuid'],
            'assigned_project_member_id' => ['nullable', 'uuid'],
        ];
    }
}
