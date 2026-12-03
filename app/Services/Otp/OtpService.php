<?php

namespace App\Services\Otp;

use App\Enums\OtpPurpose;
use App\Mail\OtpMail;
use App\Models\OtpChallenge;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class OtpService
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function issue(
        OtpPurpose $purpose,
        string $subjectType,
        string $subjectId,
        string $email,
        array $meta = [],
    ): string {
        return DB::transaction(function () use ($purpose, $subjectType, $subjectId, $email, $meta) {
            $this->retireOpen($purpose, $subjectType, $subjectId);

            $code = $this->generateCode();
            $challenge = $this->store($purpose, $subjectType, $subjectId, $email, $code, $meta);
            Mail::to($challenge->destination)->send(new OtpMail($purpose, $code));

            return $challenge->id;
        });
    }

    public function verify(?string $challengeId, OtpPurpose $purpose, string $code): OtpVerifyResult
    {
        $challenge = $this->find($challengeId, $purpose);
        if ($challenge === null) {
            return OtpVerifyResult::failed('missing');
        }

        if ($challenge->consumed_at !== null) {
            return OtpVerifyResult::failed('consumed', $challenge);
        }

        if ($challenge->expires_at->isPast()) {
            return OtpVerifyResult::failed('expired', $challenge);
        }

        if ($challenge->attempts >= $challenge->max_attempts) {
            return OtpVerifyResult::failed('locked', $challenge);
        }

        if (! Hash::check($this->normalizeCode($code), $challenge->code_hash)) {
            $challenge->increment('attempts');
            $challenge->refresh();
            if ($challenge->attempts >= $challenge->max_attempts) {
                return OtpVerifyResult::failed('locked', $challenge);
            }

            return OtpVerifyResult::failed('mismatch', $challenge);
        }

        $challenge->forceFill(['consumed_at' => now()])->save();

        return OtpVerifyResult::success($challenge->refresh());
    }

    public function resend(?string $challengeId, OtpPurpose $purpose): OtpVerifyResult
    {
        $challenge = $this->find($challengeId, $purpose);
        if ($challenge === null || $challenge->consumed_at !== null) {
            return OtpVerifyResult::failed('missing', $challenge);
        }

        if ($challenge->expires_at->isPast()) {
            return OtpVerifyResult::failed('expired', $challenge);
        }

        if ($challenge->resend_available_at->isFuture()) {
            return OtpVerifyResult::failed('cooldown', $challenge);
        }

        $code = $this->generateCode();
        $challenge->forceFill([
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'resend_available_at' => now()->addSeconds(60),
        ])->save();

        Mail::to($challenge->destination)->send(new OtpMail($purpose, $code));

        return OtpVerifyResult::success($challenge->refresh());
    }

    public function pruneExpired(): int
    {
        return OtpChallenge::query()
            ->where('expires_at', '<', now()->subDay())
            ->delete();
    }

    private function retireOpen(OtpPurpose $purpose, string $subjectType, string $subjectId): void
    {
        OtpChallenge::query()
            ->where('purpose', $purpose->value)
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function store(
        OtpPurpose $purpose,
        string $subjectType,
        string $subjectId,
        string $email,
        string $code,
        array $meta,
    ): OtpChallenge {
        return OtpChallenge::query()->create([
            'id' => (string) Str::uuid(),
            'purpose' => $purpose,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'destination' => strtolower(trim($email)),
            'channel' => 'email',
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(10),
            'attempts' => 0,
            'max_attempts' => 5,
            'resend_available_at' => now()->addSeconds(60),
            'meta' => $meta === [] ? null : $meta,
        ]);
    }

    private function find(?string $challengeId, OtpPurpose $purpose): ?OtpChallenge
    {
        if ($challengeId === null || $challengeId === '') {
            return null;
        }

        return OtpChallenge::query()
            ->whereKey($challengeId)
            ->where('purpose', $purpose->value)
            ->first();
    }

    private function generateCode(): string
    {
        return str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
    }

    private function normalizeCode(string $code): string
    {
        return preg_replace('/\D+/', '', $code) ?? '';
    }
}
