<?php

namespace App\Http\Requests;

use App\Rules\Username;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** TASK-152: settings/account profile update. */
class UpdateAccountRequest extends FormRequest
{
    public function rules(): array
    {
        $userId = $this->user()->id;

        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'username' => ['required', 'string', new Username, Rule::unique('users', 'username')->ignore($userId)],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'current_password' => ['required_with:email', 'current_password'],
        ];
    }
}
