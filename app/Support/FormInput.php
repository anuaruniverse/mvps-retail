<?php

namespace App\Support;

final class FormInput
{
    public static function old(string $key, mixed $default = null): mixed
    {
        $value = old($key, $default);

        return $value === null || is_scalar($value) ? $value : $default;
    }
}
