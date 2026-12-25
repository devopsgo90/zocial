<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendFriendRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'receiver_id' => [
                'required', 'integer',
                Rule::exists('users', 'id')->where('is_active', true),
                Rule::notIn([$this->user()->id]),
            ],
        ];
    }

    public function messages(): array
    {
        return ['receiver_id.notIn' => 'You cannot send a friend request to yourself.'];
    }
}
