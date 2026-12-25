<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** TASK-152: privacy preferences. */
class UpdatePrivacyRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'profile_visibility' => ['required', 'in:public,friends,private'],
            'privacy_default' => ['required', 'in:public,friends,private'],
            'show_friend_list' => ['required', 'boolean'],
        ];
    }
}
