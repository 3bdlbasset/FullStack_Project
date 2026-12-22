<?php

namespace App\Services;

use App\Models\Classroom;

class JoinCodeGenerator
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function generate(): string
    {
        do {
            $code = '';
            for ($index = 0; $index < 8; $index++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (Classroom::where('join_code', $code)->exists());

        return $code;
    }
}
