<?php

namespace App\Services\Students;

use Illuminate\Support\Str;

class TemporaryPasswordGenerator
{
    public function generate(): string
    {
        $characters = [chr(random_int(65, 90)), chr(random_int(97, 122)), (string) random_int(0, 9), '!@#$%&*'[random_int(0, 6)], ...str_split(Str::random(8))];

        for ($index = count($characters) - 1; $index > 0; $index--) {
            $swap = random_int(0, $index);
            [$characters[$index], $characters[$swap]] = [$characters[$swap], $characters[$index]];
        }

        return implode('', $characters);
    }
}
