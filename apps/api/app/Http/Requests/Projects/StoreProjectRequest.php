<?php

namespace App\Http\Requests\Projects;

use App\Enums\PhaseCode;
use App\Enums\ProjectType;
use App\Enums\ProjectVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:160'],
            'project_code' => ['nullable', 'string', 'min:2', 'max:32', 'regex:/^[A-Za-z0-9_-]+$/'],
            'project_type' => ['required', 'string', Rule::enum(ProjectType::class)],
            'logline' => ['nullable', 'string', 'max:500'],
            'synopsis' => ['nullable', 'string', 'max:5000'],
            'genre' => ['nullable', 'string', 'max:80'],
            'priority' => ['nullable', 'string', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'lifecycle_stage' => ['nullable', 'string', Rule::enum(PhaseCode::class)],
            'visibility' => ['nullable', 'string', Rule::enum(ProjectVisibility::class)],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'target_completion_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'lead_member_id' => ['nullable', 'uuid'],
            'tag_ids' => ['nullable', 'array', 'max:20'],
            'tag_ids.*' => ['uuid', 'distinct'],
            'frame_rate' => ['nullable', 'numeric', 'between:1,240'],
            'aspect_ratio' => ['nullable', 'string', 'max:20'],
        ];
    }
}
