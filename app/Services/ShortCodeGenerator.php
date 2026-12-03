<?php

namespace App\Services;

class ShortCodeGenerator
{
    public function generate(): string
    {
        $alphabet = config('polls.code_alphabet');
        $length = config('polls.code_length');
        $max = strlen($alphabet) - 1;

        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= $alphabet[random_int(0, $max)];
        }

        return $code;
    }
}
