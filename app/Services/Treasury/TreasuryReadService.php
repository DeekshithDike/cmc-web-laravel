<?php

namespace App\Services\Treasury;

use App\Services\Payments\NowPayments\NowPaymentsClient;
use Carbon\CarbonImmutable;
use RuntimeException;

class TreasuryReadService
{
    private const STABLE = ['usdtbsc', 'usdttrc20'];

    public function __construct(
        private readonly NowPaymentsClient $client,
        private readonly TreasuryCache $cache,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function dashboard(string $range): array
    {
        $range = $this->normalizeRange($range);

        return $this->cache->remember('treasury.dashboard.'.$range, 30, function () use ($range) {
            $balance = $this->balancePayload();
            $window = $this->window($range);
            $payments = $this->paymentsInWindow($window['from'], $window['to']);
            $payouts = $this->payoutPayload(0, 10);

            return [
                'range' => $range,
                'balance_usd' => $balance['total_usd'],
                'pending_usd' => $balance['pending_usd'],
                'payout_count' => $payouts['total'],
                'turnover_usd' => $this->money($this->turnover($payments)),
                'chart' => $this->chart($payments, $window['start'], $window['end']),
                'recent' => array_slice($this->mapPayments($payments), 0, 8),
                'refreshed_at' => now()->toIso8601String(),
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function payments(string $range, int $page, int $limit, string $query, string $status): array
    {
        $range = $this->normalizeRange($range);
        $page = max(0, $page);
        $limit = min(100, max(1, $limit));
        $query = trim($query);
        $status = strtolower(trim($status));

        if ($query !== '' && ctype_digit($query)) {
            $row = $this->findPayment($query);
            $rows = $row === null ? [] : [$row];
            if ($status !== '' && ($row['payment_status'] ?? '') !== $status) {
                $rows = [];
            }

            return $this->pageResult($range, $page, $limit, $query, $status, $rows);
        }

        if ($query !== '' || $status !== '') {
            $window = $this->window($range);
            $rows = $this->mapPayments($this->paymentsInWindow($window['from'], $window['to']));
            $rows = array_values(array_filter($rows, function (array $row) use ($query, $status) {
                if ($status !== '' && strtolower((string) $row['payment_status']) !== $status) {
                    return false;
                }
                if ($query === '') {
                    return true;
                }

                return str_contains(strtolower((string) $row['order_id']), strtolower($query))
                    || str_contains((string) $row['payment_id'], $query);
            }));

            return $this->pageResult($range, $page, $limit, $query, $status, $rows);
        }

        $payload = $this->cache->remember(
            'treasury.payments.'.$range.'.'.$page.'.'.$limit,
            15,
            function () use ($range, $page, $limit) {
                $window = $this->window($range);

                return $this->client->listPayments([
                    'limit' => $limit,
                    'page' => $page,
                    'sortBy' => 'created_at',
                    'orderBy' => 'desc',
                    'dateFrom' => $window['from'],
                    'dateTo' => $window['to'],
                ]);
            }
        );

        $rows = $this->mapPayments($this->rowsOf($payload, ['data', 'payments']));
        $total = (int) ($payload['total'] ?? count($rows));

        return [
            'range' => $range,
            'page' => $page,
            'limit' => $limit,
            'query' => '',
            'status' => '',
            'balance_usd' => $this->headerBalance(),
            'rows' => $rows,
            'total' => $total,
            'pages' => max(1, (int) ceil($total / $limit)),
            'refreshed_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payment(string $paymentId): array
    {
        if (! ctype_digit($paymentId)) {
            throw new RuntimeException('NOWPayments payment id must be numeric.');
        }

        return $this->cache->remember('treasury.payment.'.$paymentId, 10, function () use ($paymentId) {
            $payload = $this->client->getPaymentStatus($paymentId);

            return $this->mapPaymentDetail($payload);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function custody(): array
    {
        return $this->cache->remember('treasury.custody', 15, function () {
            $balance = $this->balancePayload();
            $payouts = $this->payoutPayload(0, 50);
            $conversions = $this->conversionPayload();

            return [
                'total_usd' => $balance['total_usd'],
                'coins' => $balance['coins'],
                'payouts' => $payouts['rows'],
                'conversions' => $conversions,
                'withdraw_enabled' => $this->client->twoFaConfigured(),
                'refreshed_at' => now()->toIso8601String(),
            ];
        });
    }

    private function headerBalance(): ?string
    {
        try {
            return $this->balancePayload()['total_usd'];
        } catch (RuntimeException) {
            return null;
        }
    }

    /**
     * @return array{total_usd:string,pending_usd:string,coins:list<array<string,mixed>>}
     */
    public function balancePayload(): array
    {
        return $this->cache->remember('treasury.balance', 15, function () {
            $raw = $this->client->getBalance();
            $coins = [];
            $total = '0';
            $pending = '0';

            foreach ($raw as $ticker => $row) {
                if (! is_string($ticker) || ! is_array($row)) {
                    continue;
                }
                $currency = strtolower($ticker);
                $amount = $this->decimal($row['amount'] ?? '0');
                $pendingAmount = $this->decimal($row['pendingAmount'] ?? '0');
                $usd = $this->toUsd($currency, $amount);
                $pendingUsd = $this->toUsd($currency, $pendingAmount);
                $total = $this->add($total, $usd);
                $pending = $this->add($pending, $pendingUsd);
                $coins[] = [
                    'currency' => $currency,
                    'label' => $this->coinLabel($currency),
                    'network' => $this->networkLabel($currency),
                    'amount' => $this->trimAmount($amount),
                    'pending_amount' => $this->trimAmount($pendingAmount),
                    'usd' => $this->money($usd),
                    'badge' => strtoupper(substr($this->coinLabel($currency), 0, 1)),
                ];
            }

            usort($coins, fn (array $a, array $b) => ((float) $b['usd']) <=> ((float) $a['usd']));

            return [
                'total_usd' => $this->money($total),
                'pending_usd' => $this->money($pending),
                'coins' => $coins,
            ];
        });
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function pageResult(string $range, int $page, int $limit, string $query, string $status, array $rows): array
    {
        $total = count($rows);
        $slice = array_slice($rows, $page * $limit, $limit);

        return [
            'range' => $range,
            'page' => $page,
            'limit' => $limit,
            'query' => $query,
            'status' => $status,
            'balance_usd' => $this->headerBalance(),
            'rows' => array_values($slice),
            'total' => $total,
            'pages' => max(1, (int) ceil($total / max(1, $limit))),
            'refreshed_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findPayment(string $paymentId): ?array
    {
        try {
            return $this->payment($paymentId);
        } catch (RuntimeException) {
            return null;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function paymentsInWindow(string $from, string $to): array
    {
        return $this->cache->remember('treasury.payments.window.'.$from.'.'.$to, 15, function () use ($from, $to) {
            $page = 0;
            $rows = [];
            do {
                $payload = $this->client->listPayments([
                    'limit' => 100,
                    'page' => $page,
                    'sortBy' => 'created_at',
                    'orderBy' => 'desc',
                    'dateFrom' => $from,
                    'dateTo' => $to,
                ]);
                $batch = $this->rowsOf($payload, ['data', 'payments']);
                $rows = array_merge($rows, $batch);
                $page++;
                $pages = (int) ($payload['pagesCount'] ?? ($batch === [] ? $page : $page + 1));
            } while ($page < $pages && count($rows) < 500 && $batch !== []);

            return $rows;
        });
    }

    /**
     * @return array{total:int,rows:list<array<string,mixed>>}
     */
    private function payoutPayload(int $page, int $limit): array
    {
        $payload = $this->cache->remember('treasury.payouts.'.$page.'.'.$limit, 15, function () use ($page, $limit) {
            return $this->client->listPayouts([
                'limit' => $limit,
                'page' => $page,
                'order' => 'desc',
            ]);
        });

        $rows = $this->rowsOf($payload, ['payouts', 'data', 'withdrawals']);

        return [
            'total' => (int) ($payload['total'] ?? count($rows)),
            'rows' => array_map(fn (array $row) => $this->mapPayout($row), $rows),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function conversionPayload(): array
    {
        try {
            $payload = $this->cache->remember('treasury.conversions.0', 15, function () {
                return $this->client->listConversions([
                    'limit' => 20,
                    'order' => 'DESC',
                ]);
            });
        } catch (RuntimeException) {
            return [];
        }

        return array_map(function (array $row) {
            return [
                'id' => (string) ($row['id'] ?? ''),
                'from_currency' => strtolower((string) ($row['from_currency'] ?? '')),
                'to_currency' => strtolower((string) ($row['to_currency'] ?? '')),
                'from_amount' => $this->trimAmount($this->decimal($row['from_amount'] ?? $row['amount'] ?? '0')),
                'to_amount' => $this->trimAmount($this->decimal($row['to_amount'] ?? '0')),
                'status' => strtolower((string) ($row['status'] ?? '')),
                'created_at' => $this->formatTime($row['created_at'] ?? null),
            ];
        }, $this->rowsOf($payload, ['result', 'data', 'conversions']));
    }

    /**
     * @param  list<array<string, mixed>>  $payments
     */
    private function turnover(array $payments): string
    {
        $sum = '0';
        foreach ($payments as $payment) {
            if (strtolower((string) ($payment['payment_status'] ?? '')) !== 'finished') {
                continue;
            }
            if (strtolower((string) ($payment['price_currency'] ?? '')) !== 'usd') {
                continue;
            }
            $sum = $this->add($sum, $this->decimal($payment['price_amount'] ?? '0'));
        }

        return $sum;
    }

    /**
     * @param  list<array<string, mixed>>  $payments
     * @return list<array{label:string,value:string}>
     */
    private function chart(array $payments, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $buckets = [];
        for ($day = $start; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            $buckets[$day->toDateString()] = '0';
        }

        foreach ($payments as $payment) {
            if (strtolower((string) ($payment['payment_status'] ?? '')) !== 'finished') {
                continue;
            }
            if (strtolower((string) ($payment['price_currency'] ?? '')) !== 'usd') {
                continue;
            }
            $created = $this->parseTime($payment['created_at'] ?? null);
            if ($created === null) {
                continue;
            }
            $key = $created->setTimezone($this->timezone())->toDateString();
            if (! array_key_exists($key, $buckets)) {
                continue;
            }
            $buckets[$key] = $this->add($buckets[$key], $this->decimal($payment['price_amount'] ?? '0'));
        }

        $points = [];
        foreach ($buckets as $date => $value) {
            $points[] = [
                'label' => CarbonImmutable::parse($date, $this->timezone())->format('D j'),
                'value' => $this->money($value),
            ];
        }

        return $points;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function mapPayments(array $rows): array
    {
        return array_map(fn (array $row) => $this->mapPaymentDetail($row), $rows);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function mapPaymentDetail(array $row): array
    {
        $status = strtolower((string) ($row['payment_status'] ?? $row['status'] ?? ''));

        return [
            'payment_id' => (string) ($row['payment_id'] ?? ''),
            'invoice_id' => (string) ($row['invoice_id'] ?? ''),
            'order_id' => (string) ($row['order_id'] ?? ''),
            'order_description' => (string) ($row['order_description'] ?? ''),
            'payment_status' => $status,
            'terminal' => in_array($status, ['finished', 'failed', 'refunded', 'expired'], true),
            'pay_address' => (string) ($row['pay_address'] ?? ''),
            'payin_extra_id' => (string) ($row['payin_extra_id'] ?? $row['payin_extra_id'] ?? ''),
            'price_amount' => $this->trimAmount($this->decimal($row['price_amount'] ?? '0')),
            'price_currency' => strtoupper((string) ($row['price_currency'] ?? '')),
            'pay_amount' => $this->trimAmount($this->decimal($row['pay_amount'] ?? '0')),
            'pay_currency' => strtoupper((string) ($row['pay_currency'] ?? '')),
            'actually_paid' => $this->trimAmount($this->decimal($row['actually_paid'] ?? '0')),
            'outcome_amount' => $this->trimAmount($this->decimal($row['outcome_amount'] ?? '0')),
            'outcome_currency' => strtoupper((string) ($row['outcome_currency'] ?? '')),
            'payin_hash' => (string) ($row['payin_hash'] ?? ''),
            'payout_hash' => (string) ($row['payout_hash'] ?? ''),
            'created_at' => $this->formatTime($row['created_at'] ?? null),
            'updated_at' => $this->formatTime($row['updated_at'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function mapPayout(array $row): array
    {
        $status = strtolower((string) ($row['status'] ?? ''));

        return [
            'id' => (string) ($row['id'] ?? ''),
            'batch_id' => (string) ($row['batch_withdrawal_id'] ?? ''),
            'address' => (string) ($row['address'] ?? ''),
            'currency' => strtoupper((string) ($row['currency'] ?? '')),
            'amount' => $this->trimAmount($this->decimal($row['amount'] ?? '0')),
            'status' => $status,
            'terminal' => in_array($status, ['finished', 'rejected', 'rejected_not_checked', 'cancelled'], true),
            'created_at' => $this->formatTime($row['created_at'] ?? $row['createdAt'] ?? null),
            'updated_at' => $this->formatTime($row['updated_at'] ?? $row['updatedAt'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $keys
     * @return list<array<string, mixed>>
     */
    private function rowsOf(array $payload, array $keys): array
    {
        foreach ($keys as $key) {
            if (isset($payload[$key]) && is_array($payload[$key])) {
                return array_values(array_filter($payload[$key], 'is_array'));
            }
        }

        return [];
    }

    /**
     * @return array{from:string,to:string,start:CarbonImmutable,end:CarbonImmutable}
     */
    private function window(string $range): array
    {
        $end = CarbonImmutable::now($this->timezone())->endOfDay();
        $days = match ($range) {
            '1m' => 29,
            '3m' => 89,
            default => 6,
        };
        $start = $end->subDays($days)->startOfDay();

        return [
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'start' => $start,
            'end' => $end,
        ];
    }

    private function toUsd(string $currency, string $amount): string
    {
        if ($this->isZero($amount)) {
            return '0';
        }
        if (in_array($currency, self::STABLE, true)) {
            return $amount;
        }

        $estimate = $this->cache->remember(
            'treasury.estimate.'.$currency.'.usd.'.$amount,
            300,
            fn () => $this->client->getEstimate($amount, $currency, 'usd')
        );
        $value = $estimate['estimated_amount'] ?? $estimate['estimatedAmount'] ?? '0';

        return $this->decimal($value);
    }

    private function normalizeRange(string $range): string
    {
        return in_array($range, ['7d', '1m', '3m'], true) ? $range : '7d';
    }

    private function timezone(): string
    {
        return (string) config('citymax.income.timezone', config('app.timezone', 'UTC'));
    }

    private function parseTime(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function formatTime(mixed $value): string
    {
        $parsed = $this->parseTime($value);

        return $parsed === null
            ? ''
            : $parsed->setTimezone($this->timezone())->format('j M Y, g:i a');
    }

    private function coinLabel(string $currency): string
    {
        if (str_starts_with($currency, 'usdt')) {
            return 'USDT';
        }

        return strtoupper($currency);
    }

    private function networkLabel(string $currency): string
    {
        return match (true) {
            str_contains($currency, 'bsc') || str_contains($currency, 'bep20') => 'BSC',
            str_contains($currency, 'trc') || str_ends_with($currency, 'trx') => 'TRX',
            str_contains($currency, 'erc') => 'ETH',
            default => '',
        };
    }

    private function decimal(mixed $value): string
    {
        if (is_int($value) || is_float($value)) {
            $value = number_format($value, 8, '.', '');
        }
        if (! is_string($value) || ! is_numeric($value)) {
            return '0';
        }

        return bcadd($value, '0', 8);
    }

    private function add(string $left, string $right): string
    {
        return bcadd($left, $right, 8);
    }

    private function isZero(string $amount): bool
    {
        return bccomp($amount, '0', 8) === 0;
    }

    private function money(string $amount): string
    {
        return bcadd(bcadd($amount, '0.005', 3), '0', 2);
    }

    private function trimAmount(string $amount): string
    {
        $trimmed = rtrim(rtrim(bcadd($amount, '0', 8), '0'), '.');

        return $trimmed === '' ? '0' : $trimmed;
    }
}
