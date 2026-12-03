<?php

namespace Tests\Feature;

use App\Models\TreasuryOperation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithTreasury;
use Tests\TestCase;

class SuperAdminTopupTest extends TestCase
{
    use InteractsWithTreasury;
    use RefreshDatabase;

    public function test_topup_creates_one_payment_and_repeats_do_not_call_again(): void
    {
        $this->configureNowPayments();
        $this->fakeNowPayments();
        $this->signInTreasury();

        $payload = [
            'currency' => 'usdtbsc',
            'amount' => '25',
            'idempotency_key' => 'topup-key-1',
        ];

        $this->post(route('superadmin.custody.topup'), $payload)
            ->assertRedirect(route('superadmin.custody'));

        $this->followingRedirects()
            ->post(route('superadmin.custody.topup'), $payload)
            ->assertSee('0xdeposit');

        $posts = 0;
        foreach (Http::recorded() as [$request]) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            if ($request->method() === 'POST' && str_ends_with($path, '/payment')) {
                $posts++;
                $this->assertStringStartsWith('treasury-topup-', (string) ($request->data()['order_id'] ?? ''));
                $this->assertStringNotContainsString('/invoice', $path);
            }
        }
        $this->assertSame(1, $posts);
        $this->assertSame(1, TreasuryOperation::query()->count());
    }

    public function test_zero_amount_is_rejected(): void
    {
        $this->configureNowPayments();
        $this->fakeNowPayments();
        $this->signInTreasury();

        $this->from(route('superadmin.custody'))
            ->post(route('superadmin.custody.topup'), [
                'currency' => 'usdtbsc',
                'amount' => '0',
                'idempotency_key' => 'topup-key-2',
            ])
            ->assertSessionHasErrors('amount');
    }
}
