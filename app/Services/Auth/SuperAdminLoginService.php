<?php

namespace App\Services\Auth;

use App\Enums\OtpPurpose;
use App\Models\SuperAdmin;
use App\Services\Otp\OtpService;
use App\Services\Otp\OtpVerifyResult;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class SuperAdminLoginService
{
    public function __construct(private readonly OtpService $otp) {}

    /**
     * Password match starts an email OTP. It does not sign the guard in.
     */
    public function begin(string $email, string $password): string
    {
        $email = strtolower(trim($email));
        $admin = SuperAdmin::query()->where('email', $email)->first();
        $hash = $admin?->password ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
        $matches = Hash::check($password, $hash);

        if ($admin === null || ! $matches) {
            throw ValidationException::withMessages([
                'email' => 'Invalid email or password.',
            ]);
        }

        $challengeId = $this->otp->issue(
            OtpPurpose::SuperAdminLogin,
            'super_admin',
            (string) $admin->id,
            $admin->email,
            ['ip' => request()->ip()],
        );

        session([
            'superadmin_otp_challenge_id' => $challengeId,
        ]);

        return $challengeId;
    }

    public function complete(string $code): SuperAdmin
    {
        $result = $this->otp->verify(
            session('superadmin_otp_challenge_id'),
            OtpPurpose::SuperAdminLogin,
            $code,
        );

        if (! $result->ok || $result->challenge === null) {
            throw ValidationException::withMessages([
                'code' => 'Invalid or expired code.',
            ]);
        }

        $admin = SuperAdmin::query()->find($result->challenge->subject_id);
        if ($admin === null) {
            throw ValidationException::withMessages([
                'code' => 'Invalid or expired code.',
            ]);
        }

        Auth::guard('superadmin')->login($admin);
        session()->regenerate();
        session()->forget('superadmin_otp_challenge_id');

        return $admin;
    }

    public function resend(): OtpVerifyResult
    {
        return $this->otp->resend(
            session('superadmin_otp_challenge_id'),
            OtpPurpose::SuperAdminLogin,
        );
    }

    public function logout(): void
    {
        Auth::guard('superadmin')->logout();
        session()->invalidate();
        session()->regenerateToken();
    }
}
