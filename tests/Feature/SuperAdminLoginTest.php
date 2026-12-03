<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\InteractsWithTreasury;
use Tests\TestCase;

class SuperAdminLoginTest extends TestCase
{
    use InteractsWithTreasury;
    use RefreshDatabase;

    public function test_wrong_password_sends_no_code_and_blocks_dashboard(): void
    {
        Mail::fake();
        $this->treasuryAdmin();

        $this->from(route('superadmin.login'))
            ->post(route('superadmin.login.submit'), [
                'email' => 'treasury@citymaxcrypto.com',
                'password' => 'wrong-password',
            ])
            ->assertSessionHasErrors('email');

        Mail::assertNothingSent();
        $this->get(route('superadmin.dashboard'))->assertRedirect(route('superadmin.login'));
        $this->assertGuest('superadmin');
    }

    public function test_password_without_otp_does_not_open_dashboard(): void
    {
        Mail::fake();
        $this->treasuryAdmin();
        $this->post(route('superadmin.login.submit'), [
            'email' => 'treasury@citymaxcrypto.com',
            'password' => 'Treasury@12345',
        ])->assertRedirect(route('superadmin.otp'));

        Mail::assertSent(OtpMail::class);
        $this->assertGuest('superadmin');
        $this->get(route('superadmin.dashboard'))->assertRedirect(route('superadmin.login'));
    }

    public function test_wrong_otp_and_resend_cooldown(): void
    {
        Mail::fake();
        $this->treasuryAdmin();
        $this->post(route('superadmin.login.submit'), [
            'email' => 'treasury@citymaxcrypto.com',
            'password' => 'Treasury@12345',
        ]);

        $this->from(route('superadmin.otp'))
            ->post(route('superadmin.otp.submit'), ['code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertGuest('superadmin');

        $this->from(route('superadmin.otp'))
            ->post(route('superadmin.otp.resend'))
            ->assertSessionHas('error');
    }

    public function test_valid_otp_signs_in_and_logout_clears_only_this_guard(): void
    {
        $admin = $this->signInTreasury();
        $this->get(route('superadmin.dashboard'))->assertOk();
        $this->post(route('superadmin.logout'))->assertRedirect(route('superadmin.login'));
        $this->assertGuest('superadmin');
        $this->assertGuest('admin');
        $this->assertGuest('customer');
        $this->assertDatabaseHas('super_admins', ['id' => $admin->id]);
    }

    public function test_customer_and_admin_users_cannot_use_this_login(): void
    {
        Mail::fake();
        User::factory()->admin()->create([
            'email' => 'admin@citymaxcrypto.com',
            'password' => 'Admin@12345',
        ]);
        User::factory()->customer()->create([
            'email' => 'member@citymaxcrypto.com',
            'password' => 'Customer@123',
        ]);

        $this->from(route('superadmin.login'))->post(route('superadmin.login.submit'), [
            'email' => 'admin@citymaxcrypto.com',
            'password' => 'Admin@12345',
        ])->assertSessionHasErrors('email');

        $this->from(route('superadmin.login'))->post(route('superadmin.login.submit'), [
            'email' => 'member@citymaxcrypto.com',
            'password' => 'Customer@123',
        ])->assertSessionHasErrors('email');

        Mail::assertNothingSent();
    }
}
