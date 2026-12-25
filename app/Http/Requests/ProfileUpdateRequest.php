<?php

namespace App\Http\Requests;

use App\Rules\Username;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $routeUser = $this->route('user');

        // Self-service routes (e.g. PATCH /settings/profile) carry no {user}
        // parameter: any authenticated user edits their own profile only,
        // which the controller enforces by using $request->user().
        if ($routeUser === null) {
            return $this->user() !== null;
        }

        return $this->user()?->id === (int) $routeUser->id;
    }

    public function rules(): array
    {
        $userId = $this->user()->id;

        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'username' => ['required', 'string', new Username, Rule::unique('users', 'username')->ignore($userId)],
            'bio' => ['nullable', 'string', 'max:500'],
            'location' => ['nullable', 'string', 'max:120'],
            'website' => ['nullable', 'url:http,https', 'max:300'],
            'birth_date' => ['nullable', 'date', 'before:-13 years'],
            'gender' => ['nullable', 'in:male,female,other,undisclosed'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cover_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ];
    }
}
