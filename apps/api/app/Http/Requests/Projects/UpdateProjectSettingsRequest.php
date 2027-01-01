<?php

namespace App\Http\Requests\Projects;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProjectSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'frame_rate' => ['sometimes', 'required', 'numeric', 'between:1,240'],
            'aspect_ratio' => ['sometimes', 'required', 'string', 'min:2', 'max:20'],
        ];
    }
}
