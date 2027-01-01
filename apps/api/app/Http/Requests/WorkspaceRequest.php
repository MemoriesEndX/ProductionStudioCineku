<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class WorkspaceRequest extends FormRequest
{
    public function rules(): array
    {
        $need = $this->isMethod('post') ? 'required' : 'sometimes|required';

        return ['name' => "$need|string|max:120", 'slug' => "$need|string|max:80|regex:/^[a-z0-9]+(-[a-z0-9]+)*$/", 'description' => 'nullable|string|max:1000', 'locale' => 'sometimes|in:id-ID,en-US', 'timezone' => 'sometimes|timezone', 'default_currency' => 'sometimes|regex:/^[A-Z]{3}$/', 'week_start' => 'sometimes|integer|between:1,7', 'allow_invitations' => 'sometimes|boolean'];
    }
}
