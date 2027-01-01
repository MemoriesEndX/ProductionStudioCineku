<?php

namespace App\Http\Requests\Projects;

use App\Enums\ProjectType;
use App\Enums\ProjectVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'min:2', 'max:160'],
            'project_type' => ['sometimes', 'required', 'string', Rule::enum(ProjectType::class)],
            'logline' => ['nullable', 'string', 'max:500'],
            'synopsis' => ['nullable', 'string', 'max:5000'],
            'genre' => ['nullable', 'string', 'max:80'],
            'priority' => ['sometimes', 'required', 'string', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'visibility' => ['sometimes', 'required', 'string', Rule::enum(ProjectVisibility::class)],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'target_completion_date' => ['nullable', 'date_format:Y-m-d'],
            'actual_start_date' => ['nullable', 'date_format:Y-m-d'],
            'actual_completion_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
