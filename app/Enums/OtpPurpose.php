<?php

namespace App\Enums;

enum OtpPurpose: string
{
    case SuperAdminLogin = 'superadmin_login';

    public function mailSubject(): string
    {
        return match ($this) {
            self::SuperAdminLogin => 'Your '.config('citymax.name').' treasury sign-in code',
        };
    }

    public function mailLine(): string
    {
        return match ($this) {
            self::SuperAdminLogin => 'Use this code to finish signing in to the treasury panel. It expires in 10 minutes.',
        };
    }
}
