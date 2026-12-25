<?php

namespace App\Http\Requests;

use App\Models\Group;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * TASK-134: group create validation.
 */
class StoreGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120', Rule::unique('groups', 'name')->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:2000'],
            'privacy' => ['required', Rule::in([Group::PRIVACY_PUBLIC, Group::PRIVACY_PRIVATE])],
            'category' => ['nullable', Rule::in(Group::CATEGORIES)],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cover_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'A group with that name already exists.',
        ];
    }
}
