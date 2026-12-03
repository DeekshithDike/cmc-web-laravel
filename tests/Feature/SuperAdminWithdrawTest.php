<?php

namespace Tests\Feature;

use App\Models\TreasuryAuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithTreasury;
use Tests\TestCase;

class SuperAdminWithdrawTest extends TestCase
{
    use InteractsWithTreasury;
    use RefreshDatabase;

    public function test_withdraw_succeeds_and_writes_an_audit_row(): void
    {
        $this->configureNowPayments();
        $this->fakeNowPayments();
        $admin = $this->signInTreasury();

        $preview = $this->postJson(route('superadmin.custody.withdraw.preview'), [
            'currency' => 'usdtbsc',
            'amount' => '10',
        ]);
        $preview->assertOk()->assertJsonPath('withdraw_enabled', true)->assertJsonPath('fee', '0.3');

        $this->post(route('superadmin.custody.withdraw'), [
            'currency' => 'usdtbsc',
            'amount' => '10',
            'address' => self::USDT_EVM_ADDRESS,
            'idempotency_key' => 'wd-1',
            'confirmed' => '1',
        ])->assertRedirect(route('superadmin.custody'));

        $this->assertDatabaseHas('treasury_audit_logs', [
            'super_admin_id' => $admin->id,
            'action' => 'withdraw',
            'nowpayments_id' => 'batch-77',
        ]);
        $this->assertNotNull(TreasuryAuditLog::query()->first()->created_at);

        $again = $this->post(route('superadmin.custody.withdraw'), [
            'currency' => 'usdtbsc',
            'amount' => '10',
            'address' => self::USDT_EVM_ADDRESS,
            'idempotency_key' => 'wd-1',
            'confirmed' => '1',
        ]);
        $again->assertRedirect(route('superadmin.custody'));

        $payouts = 0;
        foreach (Http::recorded() as [$request]) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            if ($request->method() === 'POST' && str_ends_with(rtrim($path, '/'), '/payout')) {
                $payouts++;
            }
        }
        $this->assertSame(1, $payouts);
    }

    public function test_withdraw_rejects_too_large_bad_address_and_missing_two_fa(): void
    {
        $this->configureNowPayments();
        $this->fakeNowPayments();
        $this->signInTreasury();

        $this->from(route('superadmin.custody'))->post(route('superadmin.custody.withdraw'), [
            'currency' => 'usdtbsc',
            'amount' => '5000',
            'address' => self::USDT_EVM_ADDRESS,
            'idempotency_key' => 'wd-big',
            'confirmed' => '1',
        ])->assertSessionHasErrors('amount');

        // Http::fake() merges stubs. The first callback always answers, so swap a fresh client.
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            if (str_ends_with($path, '/auth')) {
                return Http::response(['token' => 'jwt-token']);
            }
            if (str_ends_with($path, '/balance')) {
                return Http::response(['usdtbsc' => ['amount' => 100, 'pendingAmount' => 0]]);
            }
            if (str_ends_with($path, '/payout/fee')) {
                return Http::response(['fee' => 0.1]);
            }
            if (str_contains($path, '/min-amount/')) {
                return Http::response(['result' => 1]);
            }
            if (str_ends_with($path, '/payout/validate-address')) {
                return Http::response(['status' => 'ERROR', 'message' => 'bad']);
            }

            return Http::response(['ok' => true]);
        });

        $this->from(route('superadmin.custody'))->post(route('superadmin.custody.withdraw'), [
            'currency' => 'usdtbsc',
            'amount' => '5',
            'address' => 'not-an-address',
            'idempotency_key' => 'wd-bad',
            'confirmed' => '1',
        ])->assertSessionHasErrors('address');

        $this->configureNowPayments(false);
        $this->from(route('superadmin.custody'))->post(route('superadmin.custody.withdraw'), [
            'currency' => 'usdtbsc',
            'amount' => '5',
            'address' => self::USDT_EVM_ADDRESS,
            'idempotency_key' => 'wd-nofa',
            'confirmed' => '1',
        ])->assertSessionHasErrors('amount');

        foreach (Http::recorded() as [$request]) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $this->assertFalse($request->method() === 'POST' && str_ends_with(rtrim($path, '/'), '/payout'));
        }
    }
}
