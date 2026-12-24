<?php

namespace App\Support;

/** Menyeragamkan plat nomor ("l1234ab", "L 1234  AB") menjadi "L 1234 AB". */
final class PlateNumber
{
    public static function normalize(?string $value): ?string
    {
        $plain = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $value));

        if ($plain === '') {
            return null;
        }

        return preg_match('/^([A-Z]{1,2})(\d{1,4})([A-Z]{0,3})$/', $plain, $m)
            ? trim("{$m[1]} {$m[2]} {$m[3]}")
            : $plain;
    }
}
