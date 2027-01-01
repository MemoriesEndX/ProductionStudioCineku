<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class AccountRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => strtolower(trim($this->email))]);
        }
    }

    public function rules(): array
    {
        $email = ['email' => 'required|string|ascii|email:rfc|max:254'];
        $secret = ['password' => ['required', 'string', 'max:256', 'confirmed', Password::min(config('studio.password_min'))->letters()->numbers()]];

        return match ($this->route()->getActionMethod()) {
            'register' => $email + $secret + ['name' => 'required|string|max:120'],
            'login' => $email + ['password' => 'required|string|max:256'],
            'forgot' => $email,
            'reset' => $email + $secret + ['token' => 'required|string|max:256'],
            'confirm' => ['password' => 'required|string|max:256'],
            'change' => $secret + ['current_password' => 'required|string|max:256'],
            'update' => ['name' => 'sometimes|required|string|max:120', 'bio' => 'nullable|string|max:500', 'locale' => 'sometimes|in:id-ID,en-US', 'timezone' => 'sometimes|timezone'],
        };
    }
}
