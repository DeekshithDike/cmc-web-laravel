<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTreasury;
use Tests\TestCase;

class SuperAdminEndToEndTest extends TestCase
{
    use InteractsWithTreasury;
    use RefreshDatabase;

    public function test_treasury_journey_and_existing_admin_login_still_work(): void
    {
        $this->configureNowPayments();
        $this->fakeNowPayments();

        $this->get(route('superadmin.login'))->assertOk()->assertSee('Email', false);
        $this->get(route('superadmin.otp'))->assertRedirect(route('superadmin.login'));

        $this->signInTreasury();
        $this->get(route('superadmin.dashboard'))->assertOk()->assertSee('Statistics');
        $this->getJson(route('superadmin.payments.json'))->assertOk()->assertJsonPath('rows.0.order_id', 'CMC-INV-1');
        $this->getJson(route('superadmin.payments.show', ['paymentId' => '4611478354']))
            ->assertOk()
            ->assertJsonPath('payment_status', 'finished');

        $this->post(route('superadmin.custody.topup'), [
            'currency' => 'usdtbsc',
            'amount' => '25',
            'idempotency_key' => 'e2e-topup',
        ])->assertRedirect(route('superadmin.custody'));

        $page = $this->get(route('superadmin.custody'));
        $page->assertOk()->assertSee('0xdeposit')->assertSee('<svg', false);
        $this->assertNoNowPaymentsSecrets($page->getContent());

        $this->postJson(route('superadmin.custody.withdraw.preview'), [
            'currency' => 'usdtbsc',
            'amount' => '9000',
        ])->assertJsonPath('available', '3083.889837');

        $this->from(route('superadmin.custody'))->post(route('superadmin.custody.withdraw'), [
            'currency' => 'usdtbsc',
            'amount' => '9000',
            'address' => self::USDT_EVM_ADDRESS,
            'idempotency_key' => 'e2e-too-big',
            'confirmed' => '1',
        ])->assertSessionHasErrors('amount');

        $this->post(route('superadmin.custody.withdraw'), [
            'currency' => 'usdtbsc',
            'amount' => '12',
            'address' => self::USDT_EVM_ADDRESS,
            'idempotency_key' => 'e2e-wd',
            'confirmed' => '1',
        ])->assertRedirect(route('superadmin.custody'));

        $this->post(route('superadmin.custody.convert'), [
            'from_currency' => 'usdtbsc',
            'to_currency' => 'usdttrc20',
            'amount' => '2',
            'idempotency_key' => 'e2e-convert',
            'confirmed' => '1',
        ])->assertRedirect(route('superadmin.custody'));

        $this->post(route('superadmin.logout'))->assertRedirect(route('superadmin.login'));
        $this->get(route('superadmin.custody'))->assertRedirect(route('superadmin.login'));

        $admin = User::factory()->admin()->create([
            'email' => 'admin@citymaxcrypto.com',
            'password' => 'Admin@12345',
        ]);
        $this->post(route('admin.login.submit'), [
            'email' => 'admin@citymaxcrypto.com',
            'password' => 'Admin@12345',
        ])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertGuest('superadmin');
    }
}
