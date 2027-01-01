<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

final class LocalFaceTemplate implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        $decoded = json_decode($value, true, flags: JSON_THROW_ON_ERROR);

        return isset($decoded['encrypted_template'])
            ? json_decode(Crypt::decryptString($decoded['encrypted_template']), true, flags: JSON_THROW_ON_ERROR)
            : $decoded;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        $json = json_encode($value, JSON_THROW_ON_ERROR);

        return config('deployment.mode') === 'cloud' || config('hybrid.enabled') || config('hybrid.biometric_enabled')
            ? json_encode(['encrypted_template' => Crypt::encryptString($json)], JSON_THROW_ON_ERROR)
            : $json;
    }
}
