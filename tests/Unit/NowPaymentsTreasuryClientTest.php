<?php

namespace Tests\Unit;

use App\Services\Payments\NowPayments\NowPaymentsClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NowPaymentsTreasuryClientTest extends TestCase
{
    public function test_balance_estimate_fee_minimum_and_conversion_hit_the_api_host(): void
    {
        config([
            'payments.nowpayments.api_key' => 'test-api-key',
            'payments.nowpayments.email' => 'merchant@citymaxcrypto.com',
            'payments.nowpayments.password' => 'merchant-password',
            'payments.nowpayments.base_url' => 'https://api.nowpayments.io/v1',
        ]);

        Http::fake([
            'https://api.nowpayments.io/v1/auth' => Http::response(['token' => 'jwt-token']),
            'https://api.nowpayments.io/v1/balance' => Http::response(['usdtbsc' => ['amount' => 3, 'pendingAmount' => 0]]),
            'https://api.nowpayments.io/v1/estimate*' => Http::response(['estimated_amount' => 1.2]),
            'https://api.nowpayments.io/v1/payout/fee*' => Http::response(['fee' => 0.1]),
            'https://api.nowpayments.io/v1/payout-withdrawal/min-amount/usdtbsc' => Http::response(['result' => 1]),
            'https://api.nowpayments.io/v1/conversion*' => Http::response(['id' => 'conv-9', 'status' => 'WAITING']),
            'https://api.nowpayments.io/v1/payment' => Http::response(['payment_id' => '42', 'pay_address' => '0xabc'], 201),
        ]);

        $client = app(NowPaymentsClient::class);
        $this->assertSame(3, $client->getBalance()['usdtbsc']['amount']);
        $this->assertSame(1.2, $client->getEstimate('2', 'btc', 'usd')['estimated_amount']);
        $this->assertSame(0.1, $client->getPayoutFee('usdtbsc', '2')['fee']);
        $this->assertSame(1, $client->getMinimumPayoutAmount('usdtbsc')['result']);
        $this->assertSame('conv-9', $client->createConversion([
            'amount' => '2',
            'from_currency' => 'usdtbsc',
            'to_currency' => 'usdttrc20',
        ])['id']);
        $this->assertSame('42', (string) $client->createPayment([
            'price_amount' => 2,
            'price_currency' => 'usdtbsc',
            'pay_currency' => 'usdtbsc',
        ])['payment_id']);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'https://api.nowpayments.io/v1/balance')
                && $request->hasHeader('x-api-key', 'test-api-key')
                && str_contains((string) $request->header('Authorization')[0], 'Bearer jwt-token');
        });
    }
}
