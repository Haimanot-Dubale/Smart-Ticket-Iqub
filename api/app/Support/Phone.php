<?php

namespace App\Support;

class Phone
{
    /**
     * Accepts 9XXXXXXXX (Ethio telecom) or 7XXXXXXXX (Safaricom), also when pasted
     * with 0, 251 or +251 in front. Returns +251XXXXXXXXX, or null if invalid.
     */
    public static function normalize(?string $input): ?string
    {
        $digits = preg_replace('/[\s\-()]/', '', (string) $input);
        $digits = preg_replace('/^(\+251|251|0)(?=[79]\d{8}$)/', '', $digits);

        return preg_match('/^[79]\d{8}$/D', $digits) ? '+251'.$digits : null;
    }

    public static function mask(string $phone): string
    {
        return substr($phone, 0, 6).'****'.substr($phone, -3);
    }
}
