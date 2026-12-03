<?php

namespace Tests\Concerns;

use App\Mail\OtpMail;
use App\Models\SuperAdmin;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

trait InteractsWithTreasury
{
    protected function treasuryAdmin(): SuperAdmin
    {
        return SuperAdmin::query()->create([
            'name' => 'Treasury',
            'email' => 'treasury@citymaxcrypto.com',
            'password' => 'Treasury@12345',
        ]);
    }

    protected function configureNowPayments(bool $withTwoFa = true): void
    {
        config([
            'payments.nowpayments.api_key' => 'test-api-key',
            'payments.nowpayments.email' => 'merchant@citymaxcrypto.com',
            'payments.nowpayments.password' => 'merchant-password',
            'payments.nowpayments.two_fa_secret' => $withTwoFa ? 'JBSWY3DPEHPK3PXP' : '',
            'payments.nowpayments.base_url' => 'https://api.nowpayments.io/v1',
        ]);
    }

    protected function fakeNowPayments(): void
    {
        $created = now()->toIso8601String();
        Http::fake(function ($request) use ($created) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $method = $request->method();

            if (str_ends_with($path, '/auth')) {
                return Http::response(['token' => 'jwt-token']);
            }
            if (str_ends_with($path, '/balance')) {
                return Http::response([
                    'usdtbsc' => ['amount' => 3083.889837, 'pendingAmount' => 0],
                    'usdttrc20' => ['amount' => 0, 'pendingAmount' => 0],
                ]);
            }
            if (str_ends_with($path, '/estimate')) {
                return Http::response(['estimated_amount' => 12.5]);
            }
            if ($method === 'GET' && str_ends_with($path, '/payment')) {
                return Http::response([
                    'data' => [[
                        'payment_id' => '4611478354',
                        'invoice_id' => '9988',
                        'order_id' => 'CMC-INV-1',
                        'order_description' => 'Membership',
                        'payment_status' => 'finished',
                        'price_amount' => 100,
                        'price_currency' => 'usd',
                        'pay_amount' => 100.7,
                        'pay_currency' => 'usdtbsc',
                        'actually_paid' => 100.7,
                        'outcome_amount' => 100.13,
                        'outcome_currency' => 'usdtbsc',
                        'pay_address' => '0xabc',
                        'payin_hash' => '0xhash',
                        'created_at' => $created,
                        'updated_at' => $created,
                    ]],
                    'total' => 1,
                    'pagesCount' => 1,
                    'page' => 0,
                    'limit' => 20,
                ]);
            }
            if ($method === 'GET' && preg_match('#/payment/(\d+)$#', $path, $matches)) {
                if ($matches[1] !== '4611478354') {
                    return Http::response(['statusCode' => 404, 'message' => 'not found'], 404);
                }

                return Http::response([
                    'payment_id' => '4611478354',
                    'order_id' => 'CMC-INV-1',
                    'payment_status' => 'finished',
                    'price_amount' => 100,
                    'price_currency' => 'usd',
                    'pay_amount' => 100.7,
                    'pay_currency' => 'usdtbsc',
                    'actually_paid' => 100.7,
                    'outcome_amount' => 100.13,
                    'outcome_currency' => 'usdtbsc',
                    'pay_address' => '0xabc',
                    'created_at' => $created,
                    'updated_at' => $created,
                ]);
            }
            if ($method === 'POST' && str_ends_with($path, '/payment')) {
                return Http::response([
                    'payment_id' => '555001',
                    'pay_address' => '0xdeposit',
                    'pay_amount' => 25,
                    'pay_currency' => 'usdtbsc',
                    'payment_status' => 'waiting',
                    'order_id' => 'treasury-topup-1',
                ], 201);
            }
            if (str_ends_with($path, '/payout/fee')) {
                return Http::response(['currency' => 'usdtbsc', 'fee' => 0.3]);
            }
            if (str_contains($path, '/payout-withdrawal/min-amount/')) {
                return Http::response(['success' => true, 'result' => 1]);
            }
            if (str_ends_with($path, '/payout/validate-address')) {
                return Http::response(['status' => 'OK']);
            }
            if ($method === 'POST' && str_ends_with($path, '/verify')) {
                return Http::response(['status' => 'OK']);
            }
            if ($method === 'POST' && str_ends_with($path, '/payout')) {
                return Http::response([
                    'id' => 'batch-77',
                    'withdrawals' => [['id' => '7001', 'status' => 'CREATING']],
                ]);
            }
            if ($method === 'GET' && str_ends_with(rtrim($path, '/'), '/payout')) {
                return Http::response([
                    'total' => 1,
                    'payouts' => [[
                        'id' => '7001',
                        'batch_withdrawal_id' => 'batch-77',
                        'address' => '0xaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
                        'currency' => 'usdtbsc',
                        'amount' => 10,
                        'status' => 'FINISHED',
                        'created_at' => $created,
                    ]],
                ]);
            }
            if ($method === 'GET' && str_ends_with($path, '/conversion')) {
                return Http::response([
                    'result' => [[
                        'id' => 'conv-1',
                        'from_currency' => 'usdtbsc',
                        'to_currency' => 'usdttrc20',
                        'from_amount' => 5,
                        'to_amount' => 4.9,
                        'status' => 'FINISHED',
                        'created_at' => $created,
                    ]],
                ]);
            }
            if ($method === 'POST' && str_ends_with($path, '/conversion')) {
                return Http::response([
                    'id' => 'conv-2',
                    'status' => 'WAITING',
                ]);
            }

            return Http::response(['message' => 'unexpected '.$method.' '.$path], 500);
        });
    }

    protected function signInTreasury(?SuperAdmin $admin = null): SuperAdmin
    {
        Mail::fake();
        $admin ??= $this->treasuryAdmin();
        $this->post(route('superadmin.login.submit'), [
            'email' => $admin->email,
            'password' => 'Treasury@12345',
        ])->assertRedirect(route('superadmin.otp'));

        $code = null;
        Mail::assertSent(OtpMail::class, function (OtpMail $mail) use (&$code, $admin) {
            $code = $mail->code;

            return $mail->hasTo($admin->email);
        });

        $this->post(route('superadmin.otp.submit'), ['code' => $code])
            ->assertRedirect(route('superadmin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'superadmin');

        return $admin;
    }

    protected function assertNoNowPaymentsSecrets(string $body): void
    {
        $this->assertStringNotContainsString('test-api-key', $body);
        $this->assertStringNotContainsString('jwt-token', $body);
        $this->assertStringNotContainsString('api.nowpayments.io', $body);
        $this->assertStringNotContainsString('merchant-password', $body);
        $this->assertStringNotContainsString('JBSWY3DPEHPK3PXP', $body);
    }
}
