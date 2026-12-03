<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTreasury;
use Tests\TestCase;

class SuperAdminTreasuryReadTest extends TestCase
{
    use InteractsWithTreasury;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureNowPayments();
        $this->fakeNowPayments();
        $this->signInTreasury();
    }

    public function test_dashboard_payments_and_custody_render_api_data_only(): void
    {
        $dashboard = $this->get(route('superadmin.dashboard'));
        $dashboard->assertOk();
        $dashboard->assertSee('3083.89');
        $dashboard->assertSee('100.00');
        $dashboard->assertSee('CMC-INV-1');
        $dashboard->assertSee('superadmin/panel.js');
        $this->assertNoNowPaymentsSecrets($dashboard->getContent());

        $json = $this->getJson(route('superadmin.dashboard.json', ['range' => '7d']));
        $json->assertOk();
        $json->assertJsonPath('payout_count', 1);
        $json->assertJsonPath('turnover_usd', '100.00');
        $this->assertCount(7, $json->json('chart'));
        $this->assertNoNowPaymentsSecrets($json->getContent());

        $payments = $this->get(route('superadmin.payments', ['q' => 'CMC-INV-1']));
        $payments->assertOk()->assertSee('4611478354');
        $this->assertNoNowPaymentsSecrets($payments->getContent());

        $detail = $this->getJson(route('superadmin.payments.show', ['paymentId' => '4611478354']));
        $detail->assertOk()->assertJsonPath('pay_address', '0xabc')->assertJsonPath('terminal', true);

        $csv = $this->get(route('superadmin.payments.csv'));
        $csv->assertOk();
        $this->assertStringContainsString('CMC-INV-1', $csv->streamedContent());

        $custody = $this->get(route('superadmin.custody'));
        $custody->assertOk()->assertSee('USDT')->assertSee('Withdraw')->assertSee('Top-up')->assertSee('Convert');
        $this->assertNoNowPaymentsSecrets($custody->getContent());

        $this->getJson(route('superadmin.custody.json'))
            ->assertOk()
            ->assertJsonPath('payouts.0.id', '7001')
            ->assertJsonPath('conversions.0.id', 'conv-1');

        $this->getJson(route('superadmin.payments.show', ['paymentId' => '999']))
            ->assertNotFound();
    }

    public function test_guest_and_unknown_payment_are_closed(): void
    {
        $this->post(route('superadmin.logout'));
        $this->get(route('superadmin.payments'))->assertRedirect(route('superadmin.login'));
    }
}
