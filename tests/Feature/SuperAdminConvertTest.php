<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithTreasury;
use Tests\TestCase;

class SuperAdminConvertTest extends TestCase
{
    use InteractsWithTreasury;
    use RefreshDatabase;

    public function test_convert_posts_the_documented_body_once(): void
    {
        $this->configureNowPayments();
        $this->fakeNowPayments();
        $this->signInTreasury();

        $payload = [
            'from_currency' => 'usdtbsc',
            'to_currency' => 'usdttrc20',
            'amount' => '5',
            'idempotency_key' => 'conv-key',
            'confirmed' => '1',
        ];

        $this->post(route('superadmin.custody.convert'), $payload)
            ->assertRedirect(route('superadmin.custody'));
        $this->post(route('superadmin.custody.convert'), $payload)
            ->assertRedirect(route('superadmin.custody'));

        $posts = 0;
        foreach (Http::recorded() as [$request]) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            if ($request->method() === 'POST' && str_ends_with($path, '/conversion')) {
                $posts++;
                $this->assertSame('usdtbsc', $request->data()['from_currency']);
                $this->assertSame('usdttrc20', $request->data()['to_currency']);
            }
        }
        $this->assertSame(1, $posts);
        $this->assertDatabaseHas('treasury_audit_logs', ['action' => 'convert', 'nowpayments_id' => 'conv-2']);
    }

    public function test_convert_rejects_the_same_coin(): void
    {
        $this->configureNowPayments();
        $this->fakeNowPayments();
        $this->signInTreasury();

        $this->from(route('superadmin.custody'))->post(route('superadmin.custody.convert'), [
            'from_currency' => 'usdtbsc',
            'to_currency' => 'usdtbsc',
            'amount' => '5',
            'idempotency_key' => 'conv-same',
            'confirmed' => '1',
        ])->assertSessionHasErrors('to_currency');
    }
}
