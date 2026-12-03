<?php

namespace Tests\Feature;

use App\Enums\OtpPurpose;
use App\Mail\OtpMail;
use App\Models\OtpChallenge;
use App\Services\Otp\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OtpServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_issue_verify_resend_lock_expiry_and_prune(): void
    {
        Mail::fake();
        $otp = app(OtpService::class);

        $first = $otp->issue(OtpPurpose::SuperAdminLogin, 'super_admin', '1', 'Treasury@CityMaxCrypto.com');
        $this->assertNotSame('', $first);
        $row = OtpChallenge::query()->findOrFail($first);
        $this->assertSame('treasury@citymaxcrypto.com', $row->destination);
        $this->assertNotSame($this->sentCode(), $row->code_hash);
        $this->assertTrue(Hash::check($this->sentCode(), $row->code_hash));

        $second = $otp->issue(OtpPurpose::SuperAdminLogin, 'super_admin', '1', 'treasury@citymaxcrypto.com');
        $this->assertNotNull(OtpChallenge::query()->find($first)->consumed_at);
        $this->assertTrue($otp->verify($first, OtpPurpose::SuperAdminLogin, $this->codes()[0])->reason === 'consumed');

        $this->assertSame('mismatch', $otp->verify($second, OtpPurpose::SuperAdminLogin, '000000')->reason);
        $this->assertSame('missing', $otp->verify('missing', OtpPurpose::SuperAdminLogin, '000000')->reason);

        $this->travel(30)->seconds();
        $this->assertSame('cooldown', $otp->resend($second, OtpPurpose::SuperAdminLogin)->reason);

        $this->travel(61)->seconds();
        $resent = $otp->resend($second, OtpPurpose::SuperAdminLogin);
        $this->assertTrue($resent->ok);
        $latest = $this->codes();
        $this->assertTrue($otp->verify($second, OtpPurpose::SuperAdminLogin, end($latest))->ok);
        $this->assertSame('consumed', $otp->verify($second, OtpPurpose::SuperAdminLogin, end($latest))->reason);

        $lockedId = $otp->issue(OtpPurpose::SuperAdminLogin, 'super_admin', '2', 'other@citymaxcrypto.com');
        for ($i = 0; $i < 5; $i++) {
            $otp->verify($lockedId, OtpPurpose::SuperAdminLogin, '111111');
        }
        $this->assertSame('locked', $otp->verify($lockedId, OtpPurpose::SuperAdminLogin, '111111')->reason);

        $expiredId = $otp->issue(OtpPurpose::SuperAdminLogin, 'super_admin', '3', 'old@citymaxcrypto.com');
        OtpChallenge::query()->whereKey($expiredId)->update(['expires_at' => now()->subDays(2)]);
        $this->assertSame('expired', $otp->verify($expiredId, OtpPurpose::SuperAdminLogin, '123456')->reason);
        $this->assertSame(1, $otp->pruneExpired());
        $this->assertNull(OtpChallenge::query()->find($expiredId));
        $this->assertNotNull(OtpChallenge::query()->find($second));

        $this->artisan('otp:prune')->assertSuccessful();
    }

    private function sentCode(): string
    {
        $codes = $this->codes();

        return (string) end($codes);
    }

    /**
     * @return list<string>
     */
    private function codes(): array
    {
        $codes = [];
        Mail::assertSent(OtpMail::class, function (OtpMail $mail) use (&$codes) {
            $codes[] = $mail->code;

            return true;
        });

        return $codes;
    }
}
