<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTreasury;
use Tests\TestCase;

class SuperAdminSessionIsolationTest extends TestCase
{
    use InteractsWithTreasury;
    use RefreshDatabase;

    public function test_superadmin_cookie_is_separate_and_existing_logins_still_work(): void
    {
        $super = $this->get(route('superadmin.login'));
        $super->assertOk()->assertSee('Sign in');
        $superCookie = collect($super->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === 'cmc-superadmin-session');
        $this->assertNotNull($superCookie);
        $this->assertSame('/account.nowpayments.io', $superCookie->getPath());

        $adminPage = $this->get(route('admin.login'));
        $adminPage->assertOk()->assertSee('Admin Login');
        $adminNames = array_map(fn ($cookie) => $cookie->getName(), $adminPage->headers->getCookies());
        $this->assertNotContains('cmc-superadmin-session', $adminNames);

        $customerPage = $this->get(route('customer.login'));
        $customerPage->assertOk()->assertSee('Customer Login');

        $admin = User::factory()->admin()->create([
            'email' => 'admin@citymaxcrypto.com',
            'password' => 'Admin@12345',
        ]);
        $customer = User::factory()->customer()->create([
            'password' => 'Customer@123',
            'is_active' => true,
            'payment_status' => true,
            'expiry_date' => now()->addMonths(3)->toDateString(),
        ]);

        $this->post(route('admin.login.submit'), [
            'email' => 'admin@citymaxcrypto.com',
            'password' => 'Admin@12345',
        ])->assertRedirect(route('admin.dashboard'));

        $this->post(route('customer.login.submit'), [
            'login_id' => $customer->id,
            'password' => 'Customer@123',
        ])->assertRedirect(route('customer.dashboard'));

        $this->configureNowPayments();
        $this->fakeNowPayments();
        $this->signInTreasury();

        $this->get(route('admin.dashboard'))->assertOk();
        $this->assertAuthenticatedAs($admin, 'admin');
        $this->get(route('customer.dashboard'))->assertOk();
        $this->assertAuthenticatedAs($customer, 'customer');
        $this->get(route('superadmin.dashboard'))->assertOk();

        $saved = $this->unencryptedCookies;
        $this->unencryptedCookies = array_intersect_key($saved, ['cmc-superadmin-session' => true]);
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->unencryptedCookies = $saved;
        unset($this->unencryptedCookies['cmc-superadmin-session']);
        $this->get(route('superadmin.custody'))->assertRedirect(route('superadmin.login'));
        $this->get(route('admin.dashboard'))->assertOk();
    }
}
