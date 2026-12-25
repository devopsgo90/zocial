<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Email;
use Illuminate\Validation\Rules\Password;

/** TASK-152: complete a password reset. */
class PasswordResetRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:255', new Email],
            'password' => ['required', 'confirmed', Password::min(8)],
        ];
    }
}
