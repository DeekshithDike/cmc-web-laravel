@extends('layouts.superadmin')
@section('title', 'Dashboard')
@section('poll')
    data-poll="{{ route('superadmin.dashboard.json') }}" data-range="{{ $data['range'] ?? '7d' }}"
@endsection
@section('content')
    @php $range = $data['range'] ?? '7d'; @endphp
    <section class="sa-stats">
        <article class="sa-card">
            <h2>Balance</h2>
            <p class="sa-stat" data-field="balance_usd">~ {{ $data['balance_usd'] ?? '0.00' }} USD</p>
        </article>
        <article class="sa-card">
            <h2>Payouts</h2>
            <p class="sa-stat" data-field="payout_count">{{ $data['payout_count'] ?? 0 }}</p>
        </article>
        <article class="sa-card">
            <h2>Turnover</h2>
            <p class="sa-stat" data-field="turnover_usd">{{ $data['turnover_usd'] ?? '0.00' }} USD</p>
        </article>
    </section>

    <section class="sa-card sa-chart-card">
        <div class="sa-card-head">
            <h2>Statistics</h2>
            <div class="sa-ranges" role="tablist">
                @foreach (['7d' => '7D', '1m' => '1M', '3m' => '3M'] as $key => $label)
                    <a href="{{ route('superadmin.dashboard', ['range' => $key]) }}" @class(['is-active' => $range === $key])>{{ $label }}</a>
                @endforeach
            </div>
        </div>
        <div class="sa-chart" data-chart='@json($data['chart'] ?? [])'></div>
    </section>

    <section class="sa-card">
        <h2>Recent payments</h2>
        <div class="sa-table-wrap">
            <table class="sa-table">
                <thead>
                    <tr>
                        <th>Payment ID</th>
                        <th>Order ID</th>
                        <th>Original price</th>
                        <th>Status</th>
                        <th>Created</th>
                    </tr>
                </thead>
                <tbody data-recent>
                    @forelse (($data['recent'] ?? []) as $row)
                        <tr>
                            <td>{{ $row['payment_id'] }}</td>
                            <td>{{ $row['order_id'] }}</td>
                            <td>{{ $row['price_amount'] }} {{ $row['price_currency'] }}</td>
                            <td><span class="sa-status sa-status-{{ $row['payment_status'] }}">{{ ucfirst($row['payment_status']) }}</span></td>
                            <td>{{ $row['created_at'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No finished or open payments in this range yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
