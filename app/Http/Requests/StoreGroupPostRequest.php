<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** TASK-152: composing a post inside a group (TASK-139). */
class StoreGroupPostRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'content' => ['nullable', 'string', 'max:5000', 'required_without_all:photos,video'],
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp,gif', 'max:10240'],
            'video' => ['nullable', 'file', 'mimes:mp4,webm,mov', 'max:102400', 'mimetypes:video/mp4,video/webm,video/quicktime'],
        ];
    }

    public function messages(): array
    {
        return [
            'content.required_without_all' => 'Write something or attach media.',
            'photos.*.image' => 'Each photo must be a valid image file.',
            'video.mimetypes' => 'Videos must be MP4, WebM or QuickTime format.',
        ];
    }
}
