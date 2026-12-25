<?php

use Illuminate\Support\Str;

return [

    /*
    |--------------------------------------------------------------------------
    | Password Hashing (TASK-159 / SEC-02)
    |--------------------------------------------------------------------------
    | Default: bcrypt with cost 12. Existing hashes created at a lower cost are
    | transparently rehashed on the next successful login (the "user" provider
    | keeps rehash_on_login enabled in config/auth.php).
    */

    'driver' => env('HASH_DRIVER', 'bcrypt'),

    'bcrypt' => [
        'rounds' => env('BCRYPT_ROUNDS', 12),
        'verify' => env('HASH_VERIFY', true),
    ],

    'argon' => [
        'memory' => env('ARGON_MEMORY', 65536),
        'threads' => env('ARGON_THREADS', 1),
        'time' => env('ARGON_TIME', 4),
        'verify' => env('HASH_VERIFY', true),
    ],

    'rehash_on_login' => true,

];
