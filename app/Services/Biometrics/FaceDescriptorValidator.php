<?php

namespace App\Services\Biometrics;

final class FaceDescriptorValidator
{
    public static function isValid(mixed $descriptor): bool
    {
        if (! is_array($descriptor)
            || ! array_is_list($descriptor)
            || count($descriptor) !== (int) config('biometrics.descriptor_dimensions')) {
            return false;
        }

        foreach ($descriptor as $value) {
            if ((! is_int($value) && ! is_float($value)) || ! is_finite((float) $value)) {
                return false;
            }
        }

        return true;
    }
}
