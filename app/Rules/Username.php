<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class Username implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! preg_match('/\A[a-z0-9](?:[a-z0-9._]|_(?=[a-z0-9])){2,28}[a-z0-9]\z/D', (string) $value)) {
            $fail('The :attribute must be 4-30 characters: lowercase letters, numbers, dots and underscores, cannot start or end with punctuation.');
        }

        $reserved = ['admin', 'root', 'zocial', 'support', 'api', 'static', 'assets', 'login', 'register',
            'settings', 'search', 'groups', 'messages', 'notifications', 'feed', 'help', 'about', 'media'];

        if (in_array(mb_strtolower((string) $value), $reserved, true)) {
            $fail('This username is reserved.');
        }
    }
}
