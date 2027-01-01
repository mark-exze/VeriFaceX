<?php

namespace App\Support;

final class PageSize
{
    public const OPTIONS = [10, 12, 15, 20, 25, 30, 50, 100];

    public static function parameter(string $pageName): string
    {
        return $pageName === 'page' ? 'per_page' : $pageName.'_size';
    }

    public static function resolve(int $default, string $pageName = 'page'): int
    {
        $size = request()->query(self::parameter($pageName));

        return is_string($size) && ctype_digit($size) && in_array((int) $size, self::OPTIONS, true)
            ? (int) $size
            : $default;
    }
}
