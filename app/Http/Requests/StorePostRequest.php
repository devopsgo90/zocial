<?php

namespace App\Http\Requests;

use App\Models\Post;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'content' => ['nullable', 'string', 'max:5000', 'required_without_all:photos,video'],
            'visibility' => ['required', Rule::in([Post::VISIBILITY_PUBLIC, Post::VISIBILITY_FRIENDS, Post::VISIBILITY_PRIVATE])],
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp,gif', 'max:10240'],
            'video' => ['nullable', 'file', 'mimes:mp4,webm,mov', 'max:102400', 'mimetypes:video/mp4,video/webm,video/quicktime'],
        ];
    }

    public function messages(): array
    {
        return [
            'photos.*.image' => 'Each photo must be a valid image file.',
            'photos.*.max' => 'Each photo must be 10 MB or smaller.',
            'video.max' => 'The video must be 100 MB or smaller.',
            'video.mimetypes' => 'Videos must be MP4, WebM or QuickTime format.',
        ];
    }
}
