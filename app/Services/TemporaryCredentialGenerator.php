<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;

class TemporaryCredentialGenerator
{
    public static function password(int $length = 14): string
    {
        $characters = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%';
        $password = '';

        for ($i = 0; $i < $length; $i++) {
            $password .= $characters[random_int(0, strlen($characters) - 1)];
        }

        return $password;
    }

    public static function staffUsername(string $name, ?string $employeeNumber = null): string
    {
        $base = Str::lower(preg_replace('/[^a-z0-9]+/i', '', Str::slug($name)));
        $base = $base !== '' ? substr($base, 0, 18) : 'staff';

        if ($employeeNumber) {
            $number = preg_replace('/[^0-9]/', '', $employeeNumber);
            if ($number !== '') {
                $base = substr($base, 0, 10) . substr($number, -6);
            }
        }

        return self::uniqueUsername($base);
    }

    public static function studentUsername(string $admissionNumber): string
    {
        $base = 's' . preg_replace('/[^0-9]/', '', $admissionNumber);
        $base = $base !== 's' ? $base : 'student' . Str::lower(Str::random(6));

        return self::uniqueUsername($base);
    }

    private static function uniqueUsername(string $base): string
    {
        $base = substr(strtolower($base), 0, 50);
        $candidate = $base;
        $suffix = 1;

        while (User::where('username', $candidate)->exists()) {
            $suffixText = (string) $suffix++;
            $candidate = substr($base, 0, 50 - strlen($suffixText)) . $suffixText;
        }

        return $candidate;
    }
}
