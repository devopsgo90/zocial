<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** TASK-152: sending into an existing 1:1 conversation. */
class StoreMessageRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:1', 'max:2000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->body)) {
            $this->merge(['body' => trim($this->body)]);
        }
    }
}
