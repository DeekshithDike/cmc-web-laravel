<?php

namespace App\Services\Otp;

use App\Models\OtpChallenge;

class OtpVerifyResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly string $reason,
        public readonly ?OtpChallenge $challenge = null,
    ) {}

    public static function success(OtpChallenge $challenge): self
    {
        return new self(true, 'success', $challenge);
    }

    public static function failed(string $reason, ?OtpChallenge $challenge = null): self
    {
        return new self(false, $reason, $challenge);
    }
}
