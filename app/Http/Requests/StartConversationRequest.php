<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** TASK-152: starting a new 1:1 conversation. */
class StartConversationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'receiver_id' => ['required', 'integer', 'exists:users,id'],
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
