<?php

namespace App\Http\Requests;

use App\Models\Post;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** TASK-152: sharing a post (comment + visibility of the share wrapper). */
class SharePostRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'comment' => ['nullable', 'string', 'max:500'],
            'visibility' => ['required', Rule::in([Post::VISIBILITY_PUBLIC, Post::VISIBILITY_FRIENDS, Post::VISIBILITY_PRIVATE])],
        ];
    }
}
