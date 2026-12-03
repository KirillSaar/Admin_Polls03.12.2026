<?php


return [
    'code_length' => 12,
    'code_alphabet' => 'abcdef0123456789',
    'code_pattern' => '[a-f0-9]{12}',
    'code_attempts' => 5,

    'timezone' => 'Asia/Bishkek',

    'suspicious_seconds_per_question' => 2,

    'visit_dedupe_minutes' => 30,

    'submit_per_minute' => 10,
    'api_per_minute' => 60,
    'login_max_attempts' => 5,
    'login_decay_seconds' => 60,
];
