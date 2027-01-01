<?php

namespace App\Services\Hybrid;

final class EventSignature
{
    public static function sign(string $body, string $time, string $secret): string
    {
        return hash_hmac('sha256', "POST\n/api/hybrid/events\n".$time."\n".hash('sha256', $body), $secret);
    }
}
