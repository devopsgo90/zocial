<?php

namespace App\Http\Requests;

use App\Models\Post;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** TASK-152: editing a post (content + visibility). */
class UpdatePostRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'content' => ['required_with:type', 'nullable', 'string', 'max:5000'],
            'visibility' => ['required', Rule::in([Post::VISIBILITY_PUBLIC, Post::VISIBILITY_FRIENDS, Post::VISIBILITY_PRIVATE])],
        ];
    }
}
