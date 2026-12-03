<?php

namespace App\Services\Payments\NowPayments;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin HTTP client for the official NOWPayments API used by this app:
 * receive invoice + IPN, send payout + IPN.
 *
 * Docs: https://documenter.getpostman.com/view/7907941/2s93JusNJt
 * Receive: POST /invoice + IPN (x-nowpayments-sig HMAC-SHA512)
 * Status:  GET /payment/{payment_id} (API key), GET /payment?invoiceId= (JWT + API key)
 * Send:    POST /auth → JWT, POST /payout, POST /payout/{id}/verify (2FA)
 * Payout:  GET /payout/{payout_id} (API key only), GET /payout?batch_id= (list)
 */
class NowPaymentsClient
{
    public function configured(): bool
    {
        return filled(config('payments.nowpayments.api_key'));
    }

    public function payoutConfigured(): bool
    {
        return $this->configured()
            && filled(config('payments.nowpayments.email'))
            && filled(config('payments.nowpayments.password'));
    }

    public function twoFaConfigured(): bool
    {
        return filled(config('payments.nowpayments.two_fa_secret'));
    }

    public function createInvoice(array $payload): array
    {
        return $this->request()->post($this->url('/invoice'), $payload)->throw()->json();
    }

    /**
     * POST /v1/payment — direct payment with a deposit address.
     * Used by the treasury top-up screen. Member checkout keeps using createInvoice().
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createPayment(array $payload): array
    {
        $decoded = $this->request()->post($this->url('/payment'), $payload)->throw()->json();
        if (! is_array($decoded)) {
            throw new RuntimeException('NOWPayments payment did not return JSON.');
        }

        return $decoded;
    }

    public function validateAddress(string $address, string $currency, ?string $extraId = null): array
    {
        $body = [
            'address' => $address,
            'currency' => strtolower($currency),
        ];
        if ($extraId !== null && $extraId !== '') {
            $body['extra_id'] = $extraId;
        }

        $response = $this->request()->post($this->url('/payout/validate-address'), $body)->throw();

        return $this->decodeOkOrJson($response->body(), $response->json());
    }

    public function createPayout(array $withdrawals, ?string $ipnCallbackUrl = null): array
    {
        $body = ['withdrawals' => $withdrawals];
        if ($ipnCallbackUrl) {
            $body['ipn_callback_url'] = $ipnCallbackUrl;
        }

        $response = $this->request()
            ->withToken($this->bearerToken())
            ->post($this->url('/payout'), $body)
            ->throw();

        $decoded = $response->json();
        if (! is_array($decoded)) {
            throw new RuntimeException('NOWPayments payout did not return JSON.');
        }

        return $decoded;
    }

    /**
     * Required by NOWPayments: payouts stay CREATING until verified with 2FA.
     *
     * @see POST /v1/payout/{batch-withdrawal-id}/verify
     */
    public function verifyPayout(string $batchWithdrawalId, ?string $verificationCode = null): array
    {
        $code = $verificationCode ?? $this->generateTotpCode();

        $response = $this->request()
            ->withToken($this->bearerToken())
            ->post($this->url('/payout/'.$batchWithdrawalId.'/verify'), [
                'verification_code' => $code,
            ])
            ->throw();

        return $this->decodeOkOrJson($response->body(), $response->json());
    }

    /**
     * GET /v1/payment/{payment_id} — API key only (no JWT).
     * Same body shape as the payment IPN.
     */
    public function getPaymentStatus(string $paymentId): array
    {
        $paymentId = trim($paymentId);
        if (! ctype_digit($paymentId)) {
            throw new RuntimeException('NOWPayments payment id must be numeric.');
        }

        $response = $this->request()->get($this->url('/payment/'.$paymentId));

        return $this->decodePayoutLookup($response, 'payment status');
    }

    /**
     * GET /v1/payment?invoiceId=&limit=&page= — JWT + API key.
     *
     * @param  array<string, scalar|null>  $query
     * @return array<string, mixed>
     */
    public function listPayments(array $query = []): array
    {
        $response = $this->request()
            ->withToken($this->bearerToken())
            ->get($this->url('/payment'), $this->filterQuery($query));

        return $this->decodePayoutLookup($response, 'payment list');
    }

    /**
     * GET /v1/payout/{payout_id} — API key only (no JWT).
     * payout_id is the numeric payout item id from create-payout withdrawals[].id.
     */
    public function getPayoutStatus(string $payoutId): array
    {
        $payoutId = trim($payoutId);
        if (! ctype_digit($payoutId)) {
            throw new RuntimeException('NOWPayments payout id must be numeric.');
        }

        $response = $this->request()->get($this->url('/payout/'.$payoutId));

        return $this->decodePayoutLookup($response, 'payout status');
    }

    /**
     * GET /v1/payout?batch_id=&status=&limit=&page= — API key only.
     *
     * @param  array<string, scalar|null>  $query
     * @return array<string, mixed>
     */
    public function listPayouts(array $query = []): array
    {
        $response = $this->request()->get($this->url('/payout'), $this->filterQuery($query));

        return $this->decodePayoutLookup($response, 'payout list');
    }

    /**
     * GET /v1/balance — JWT + API key.
     *
     * @return array<string, mixed>
     */
    public function getBalance(): array
    {
        $response = $this->request()
            ->withToken($this->bearerToken())
            ->get($this->url('/balance'));

        return $this->decodePayoutLookup($response, 'balance');
    }

    /**
     * GET /v1/estimate
     *
     * @return array<string, mixed>
     */
    public function getEstimate(string $amount, string $from, string $to): array
    {
        $response = $this->request()->get($this->url('/estimate'), [
            'amount' => $amount,
            'currency_from' => strtolower($from),
            'currency_to' => strtolower($to),
        ]);

        return $this->decodePayoutLookup($response, 'estimate');
    }

    /**
     * GET /v1/payout/fee
     *
     * @return array<string, mixed>
     */
    public function getPayoutFee(string $currency, string $amount): array
    {
        $response = $this->request()->get($this->url('/payout/fee'), [
            'currency' => strtolower($currency),
            'amount' => $amount,
        ]);

        return $this->decodePayoutLookup($response, 'payout fee');
    }

    /**
     * GET /v1/payout-withdrawal/min-amount/{currency}
     *
     * @return array<string, mixed>
     */
    public function getMinimumPayoutAmount(string $currency): array
    {
        $currency = strtolower($currency);
        $response = $this->request()->get($this->url('/payout-withdrawal/min-amount/'.$currency));

        return $this->decodePayoutLookup($response, 'minimum payout');
    }

    /**
     * GET /v1/conversion — JWT + API key.
     *
     * @param  array<string, scalar|null>  $query
     * @return array<string, mixed>
     */
    public function listConversions(array $query = []): array
    {
        $response = $this->request()
            ->withToken($this->bearerToken())
            ->get($this->url('/conversion'), $this->filterQuery($query));

        return $this->decodePayoutLookup($response, 'conversion list');
    }

    /**
     * POST /v1/conversion — JWT + API key.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createConversion(array $payload): array
    {
        $response = $this->request()
            ->withToken($this->bearerToken())
            ->post($this->url('/conversion'), $payload);

        return $this->decodePayoutLookup($response, 'conversion');
    }

    public function verifyIpnSignature(?string $rawBody, ?string $signature): bool
    {
        $secret = (string) config('payments.nowpayments.ipn_secret');
        if ($secret === '' || $rawBody === null || $signature === null || $signature === '') {
            return false;
        }

        $data = json_decode($rawBody, true);
        if (! is_array($data)) {
            return false;
        }

        $sorted = $this->sortRecursive($data);
        // Official PHP sample: json_encode(..., JSON_UNESCAPED_SLASHES) after recursive ksort.
        $encoded = json_encode($sorted, JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            return false;
        }

        $hmac = hash_hmac('sha512', $encoded, trim($secret));

        return hash_equals($hmac, $signature);
    }

    public function generateTotpCode(?string $secret = null, ?int $timestamp = null): string
    {
        $secret = $secret ?? (string) config('payments.nowpayments.two_fa_secret');
        if ($secret === '') {
            throw new RuntimeException('NOWPayments 2FA secret is not configured (NOWPAYMENTS_2FA_SECRET).');
        }

        $key = $this->base32Decode($secret);
        if ($key === '') {
            throw new RuntimeException('NOWPayments 2FA secret is invalid base32.');
        }

        $time = intdiv($timestamp ?? time(), 30);
        $binaryTime = pack('N*', 0, $time);
        $hash = hash_hmac('sha1', $binaryTime, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = (
            ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF)
        ) % 1_000_000;

        return str_pad((string) $value, 6, '0', STR_PAD_LEFT);
    }

    private function bearerToken(): string
    {
        $cacheKey = 'nowpayments.jwt';

        return Cache::remember($cacheKey, now()->addMinutes((int) config('payments.nowpayments.jwt_cache_minutes', 4)), function () {
            $response = Http::acceptJson()
                ->asJson()
                ->timeout((int) config('payments.nowpayments.auth_timeout', 20))
                ->post($this->url('/auth'), [
                    'email' => config('payments.nowpayments.email'),
                    'password' => config('payments.nowpayments.password'),
                ])
                ->throw()
                ->json();

            $token = $response['token'] ?? null;
            if (! is_string($token) || $token === '') {
                throw new RuntimeException('NOWPayments auth did not return a token.');
            }

            return $token;
        });
    }

    private function request(): PendingRequest
    {
        if (! $this->configured()) {
            throw new RuntimeException('NOWPayments API key is not configured.');
        }

        return Http::acceptJson()
            ->asJson()
            ->timeout((int) config('payments.nowpayments.http_timeout', 30))
            ->withHeaders([
                'x-api-key' => (string) config('payments.nowpayments.api_key'),
            ]);
    }

    private function url(string $path): string
    {
        return rtrim((string) config('payments.nowpayments.base_url'), '/').'/'.ltrim($path, '/');
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @return array<string, scalar>
     */
    private function filterQuery(array $query): array
    {
        $filtered = [];
        foreach ($query as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $filtered[$key] = $value;
        }

        return $filtered;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodePayoutLookup(Response $response, string $what): array
    {
        $json = $response->json();
        $code = $response->status();
        $message = is_array($json) ? trim((string) ($json['message'] ?? $json['error'] ?? '')) : '';
        $apiCode = is_array($json) ? (int) ($json['statusCode'] ?? 0) : 0;

        if ($code === 404 || $apiCode === 404) {
            throw new RuntimeException('NOWPayments '.$what.' was not found.');
        }
        if ($code === 401 || $code === 403 || $apiCode === 401 || $apiCode === 403) {
            throw new RuntimeException('NOWPayments rejected the API key for '.$what.'.');
        }
        if ($code >= 400 || (is_array($json) && ($json['status'] ?? null) === false)) {
            throw new RuntimeException(
                'NOWPayments '.$what.' failed'.($message !== '' ? ': '.$message : ' (HTTP '.$code.').')
            );
        }
        if (! is_array($json)) {
            throw new RuntimeException('NOWPayments '.$what.' did not return JSON.');
        }

        return $json;
    }

    /**
     * NOWPayments returns plain "OK" for some 200s (validate-address, verify payout)
     * and JSON objects for others.
     *
     * @param  array<string, mixed>|null  $json
     * @return array<string, mixed>
     */
    private function decodeOkOrJson(string $rawBody, mixed $json): array
    {
        if (is_array($json)) {
            return $json;
        }

        $trimmed = trim($rawBody);
        if (strcasecmp($trimmed, 'OK') === 0 || $trimmed === '"OK"') {
            return ['status' => 'OK', 'result' => true];
        }

        return [
            'status' => 'ERROR',
            'message' => $trimmed !== '' ? $trimmed : 'Unexpected NOWPayments response',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sortRecursive(array $data): array
    {
        ksort($data);
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->sortRecursive($value);
            }
        }

        return $data;
    }

    private function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/\s+/', '', $secret) ?? '');
        $secret = rtrim($secret, '=');
        $map = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $buffer = 0;
        $bitsLeft = 0;
        $result = '';

        for ($i = 0, $len = strlen($secret); $i < $len; $i++) {
            $val = strpos($map, $secret[$i]);
            if ($val === false) {
                continue;
            }
            $buffer = ($buffer << 5) | $val;
            $bitsLeft += 5;
            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $result .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $result;
    }
}
