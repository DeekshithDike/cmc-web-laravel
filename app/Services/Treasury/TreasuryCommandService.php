<?php

namespace App\Services\Treasury;

use App\Models\SuperAdmin;
use App\Models\TreasuryAuditLog;
use App\Models\TreasuryOperation;
use App\Services\Payments\NowPayments\NowPaymentsClient;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class TreasuryCommandService
{
    public function __construct(
        private readonly NowPaymentsClient $client,
        private readonly TreasuryCache $cache,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function previewWithdraw(string $currency, string $amount): array
    {
        $currency = $this->currency($currency);
        $amount = $this->amount($amount);
        $quote = $this->quote($currency, $amount);

        return array_merge($quote, [
            'withdraw_enabled' => $this->client->twoFaConfigured(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function withdraw(
        SuperAdmin $admin,
        string $currency,
        string $amount,
        string $address,
        string $idempotencyKey,
        string $ip,
    ): array {
        $currency = $this->currency($currency);
        $amount = $this->amount($amount);
        $address = trim($address);
        if ($address === '' || strlen($address) > 200) {
            throw ValidationException::withMessages(['address' => 'Enter a payout wallet address.']);
        }
        if (! $this->client->twoFaConfigured()) {
            throw ValidationException::withMessages([
                'amount' => 'Withdraw is disabled until NOWPAYMENTS_2FA_SECRET is configured.',
            ]);
        }

        $hash = $this->hash('withdraw', [
            'currency' => $currency,
            'amount' => $amount,
            'address' => $address,
        ]);
        $operation = $this->claim($admin, $idempotencyKey, 'withdraw', $hash);
        if ($operation->nowpayments_id !== null) {
            return $operation->meta ?? [];
        }

        $quote = $this->quote($currency, $amount);
        if (bccomp($amount, $quote['minimum'], 8) < 0) {
            $this->release($operation);
            throw ValidationException::withMessages([
                'amount' => 'Amount is below the NOWPayments minimum of '.$quote['minimum'].' '.$currency.'.',
            ]);
        }
        if (bccomp($amount, $quote['available_after_fee'], 8) > 0) {
            $this->release($operation);
            throw ValidationException::withMessages([
                'amount' => 'Amount is above the available balance after the network fee.',
            ]);
        }

        $addressCheck = $this->client->validateAddress($address, $currency);
        if (strtoupper((string) ($addressCheck['status'] ?? '')) === 'ERROR') {
            $this->release($operation);
            throw ValidationException::withMessages([
                'address' => 'NOWPayments rejected that wallet address.',
            ]);
        }

        try {
            $created = $this->client->createPayout([[
                'address' => $address,
                'currency' => $currency,
                'amount' => (float) $amount,
                'unique_external_id' => 'TREASURY-WD-'.$operation->id,
            ]]);
            $batchId = (string) ($created['id'] ?? '');
            if ($batchId === '') {
                throw new RuntimeException('NOWPayments payout did not return a batch id.');
            }
            $this->client->verifyPayout($batchId);
        } catch (\Throwable $e) {
            $this->audit($admin, 'withdraw_failed', $amount, $currency, $address, null, $ip, [
                'error' => $e->getMessage(),
            ]);
            $this->release($operation);
            throw $e;
        }

        $result = [
            'batch_id' => $batchId,
            'currency' => $currency,
            'amount' => $amount,
            'address' => $address,
            'fee' => $quote['fee'],
            'status' => 'creating',
        ];
        $operation->forceFill([
            'nowpayments_id' => $batchId,
            'meta' => $result,
        ])->save();
        $this->audit($admin, 'withdraw', $amount, $currency, $address, $batchId, $ip, $result);
        $this->cache->forgetLists();

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function topUp(
        SuperAdmin $admin,
        string $currency,
        string $amount,
        string $idempotencyKey,
        string $ip,
    ): array {
        $currency = $this->currency($currency);
        $amount = $this->amount($amount);
        $hash = $this->hash('topup', ['currency' => $currency, 'amount' => $amount]);
        $operation = $this->claim($admin, $idempotencyKey, 'topup', $hash);
        if ($operation->nowpayments_id !== null) {
            return $operation->meta ?? [];
        }

        try {
            $created = $this->client->createPayment([
                'price_amount' => (float) $amount,
                'price_currency' => $currency,
                'pay_currency' => $currency,
                'order_id' => 'treasury-topup-'.$operation->id,
                'order_description' => 'Custody top-up',
            ]);
        } catch (\Throwable $e) {
            $this->audit($admin, 'topup_failed', $amount, $currency, null, null, $ip, [
                'error' => $e->getMessage(),
            ]);
            $this->release($operation);
            throw $e;
        }

        $paymentId = (string) ($created['payment_id'] ?? '');
        $result = [
            'payment_id' => $paymentId,
            'pay_address' => (string) ($created['pay_address'] ?? ''),
            'pay_amount' => (string) ($created['pay_amount'] ?? $amount),
            'pay_currency' => strtoupper((string) ($created['pay_currency'] ?? $currency)),
            'payin_extra_id' => (string) ($created['payin_extra_id'] ?? ''),
            'payment_status' => strtolower((string) ($created['payment_status'] ?? 'waiting')),
            'order_id' => (string) ($created['order_id'] ?? ''),
        ];
        $operation->forceFill([
            'nowpayments_id' => $paymentId,
            'meta' => $result,
        ])->save();
        $this->audit($admin, 'topup', $amount, $currency, $result['pay_address'], $paymentId, $ip, $result);
        $this->cache->forgetLists();

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function convert(
        SuperAdmin $admin,
        string $from,
        string $to,
        string $amount,
        string $idempotencyKey,
        string $ip,
    ): array {
        $from = $this->currency($from);
        $to = $this->currency($to);
        $amount = $this->amount($amount);
        if ($from === $to) {
            throw ValidationException::withMessages([
                'to_currency' => 'Choose a different coin to convert into.',
            ]);
        }

        $hash = $this->hash('convert', ['from' => $from, 'to' => $to, 'amount' => $amount]);
        $operation = $this->claim($admin, $idempotencyKey, 'convert', $hash);
        if ($operation->nowpayments_id !== null) {
            return $operation->meta ?? [];
        }

        try {
            $created = $this->client->createConversion([
                'amount' => $amount,
                'from_currency' => $from,
                'to_currency' => $to,
            ]);
        } catch (\Throwable $e) {
            $this->audit($admin, 'convert_failed', $amount, $from, null, null, $ip, [
                'to_currency' => $to,
                'error' => $e->getMessage(),
            ]);
            $this->release($operation);
            throw $e;
        }

        $conversionId = (string) ($created['id'] ?? $created['result'] ?? '');
        $result = [
            'id' => $conversionId,
            'from_currency' => $from,
            'to_currency' => $to,
            'amount' => $amount,
            'status' => strtolower((string) ($created['status'] ?? 'waiting')),
        ];
        $operation->forceFill([
            'nowpayments_id' => $conversionId !== '' ? $conversionId : 'convert-'.$operation->id,
            'meta' => $result,
        ])->save();
        $this->audit($admin, 'convert', $amount, $from, null, $operation->nowpayments_id, $ip, $result);
        $this->cache->forgetLists();

        return $result;
    }

    /**
     * @return array{currency:string,amount:string,fee:string,minimum:string,available:string,available_after_fee:string,usd:string}
     */
    private function quote(string $currency, string $amount): array
    {
        $balance = $this->client->getBalance();
        $row = $balance[$currency] ?? [];
        $available = $this->decimal(is_array($row) ? ($row['amount'] ?? '0') : '0');
        $feePayload = $this->client->getPayoutFee($currency, $amount);
        $minPayload = $this->client->getMinimumPayoutAmount($currency);
        $fee = $this->decimal($feePayload['fee'] ?? $feePayload['estimated_fee'] ?? '0');
        $minimum = $this->decimal($minPayload['result'] ?? $minPayload['min_amount'] ?? $minPayload['minAmount'] ?? '0');
        $afterFee = bccomp($available, $fee, 8) > 0 ? bcsub($available, $fee, 8) : '0';

        return [
            'currency' => $currency,
            'amount' => $amount,
            'fee' => $this->trim($fee),
            'minimum' => $this->trim($minimum),
            'available' => $this->trim($available),
            'available_after_fee' => $this->trim($afterFee),
            'usd' => in_array($currency, ['usdtbsc', 'usdttrc20'], true) ? bcadd($amount, '0', 2) : $amount,
        ];
    }

    private function claim(SuperAdmin $admin, string $key, string $action, string $hash): TreasuryOperation
    {
        $key = trim($key);
        if ($key === '' || strlen($key) > 80) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Refresh the page and try again.',
            ]);
        }

        try {
            return DB::transaction(function () use ($admin, $key, $action, $hash) {
                $existing = TreasuryOperation::query()
                    ->where('idempotency_key', $key)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    if (! hash_equals($existing->request_hash, $hash)) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'This request was already used for a different payment.',
                        ]);
                    }
                    if ($existing->nowpayments_id === null) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'This request is already being processed.',
                        ]);
                    }

                    return $existing;
                }

                return TreasuryOperation::query()->create([
                    'idempotency_key' => $key,
                    'action' => $action,
                    'request_hash' => $hash,
                    'super_admin_id' => $admin->id,
                    'meta' => ['state' => 'pending'],
                ]);
            });
        } catch (QueryException $e) {
            $existing = TreasuryOperation::query()->where('idempotency_key', $key)->first();
            if ($existing !== null && hash_equals($existing->request_hash, $hash) && $existing->nowpayments_id !== null) {
                return $existing;
            }

            throw $e;
        }
    }

    private function release(TreasuryOperation $operation): void
    {
        if ($operation->nowpayments_id === null) {
            $operation->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function audit(
        SuperAdmin $admin,
        string $action,
        string $amount,
        string $currency,
        ?string $address,
        ?string $nowpaymentsId,
        string $ip,
        array $meta,
    ): void {
        TreasuryAuditLog::query()->create([
            'super_admin_id' => $admin->id,
            'action' => $action,
            'amount' => $amount,
            'currency' => $currency,
            'address' => $address,
            'nowpayments_id' => $nowpaymentsId,
            'ip' => $ip,
            'meta' => $meta,
        ]);
    }

    /**
     * @param  array<string, string>  $parts
     */
    private function hash(string $action, array $parts): string
    {
        return hash('sha256', $action.'|'.json_encode($parts));
    }

    private function currency(string $currency): string
    {
        $currency = strtolower(trim($currency));
        if (! preg_match('/^[a-z][a-z0-9]{1,19}$/', $currency)) {
            throw ValidationException::withMessages([
                'currency' => 'Choose a supported coin.',
            ]);
        }

        return $currency;
    }

    private function amount(string $amount): string
    {
        $amount = trim($amount);
        if (! preg_match('/^\d+(\.\d{1,8})?$/', $amount) || bccomp($amount, '0', 8) <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Enter an amount greater than zero.',
            ]);
        }

        return bcadd($amount, '0', 8);
    }

    private function decimal(mixed $value): string
    {
        if (is_int($value) || is_float($value)) {
            $value = number_format($value, 8, '.', '');
        }
        if (! is_string($value) || ! is_numeric($value)) {
            return '0.00000000';
        }

        return bcadd($value, '0', 8);
    }

    private function trim(string $amount): string
    {
        $trimmed = rtrim(rtrim($amount, '0'), '.');

        return $trimmed === '' ? '0' : $trimmed;
    }
}
