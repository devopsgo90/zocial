<?php

namespace App\Http\Requests;

use App\Models\Group;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * TASK-138: group settings edit validation. Slug is regenerated from the
 * name on change (Group::makeSlug skips taken slugs); direct slug input
 * is not accepted.
 */
class UpdateGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Group $group */
        $group = $this->route('group');

        return $this->user()?->can('update', $group) ?? false;
    }

    public function rules(): array
    {
        /** @var Group $group */
        $group = $this->route('group');

        return [
            'name' => ['required', 'string', 'min:3', 'max:120', Rule::unique('groups', 'name')->whereNull('deleted_at')->ignore($group->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'privacy' => ['required', Rule::in([Group::PRIVACY_PUBLIC, Group::PRIVACY_PRIVATE])],
            'category' => ['nullable', Rule::in(Group::CATEGORIES)],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cover_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ];
    }
}
