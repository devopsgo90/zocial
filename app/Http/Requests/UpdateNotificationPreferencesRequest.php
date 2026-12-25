<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** TASK-152: notification preference toggles. */
class UpdateNotificationPreferencesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'notify_friend_requests' => ['required', 'boolean'],
            'notify_likes' => ['required', 'boolean'],
            'notify_comments' => ['required', 'boolean'],
            'notify_shares' => ['required', 'boolean'],
            'notify_messages' => ['required', 'boolean'],
        ];
    }
}
