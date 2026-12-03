@extends('layouts.superadmin')
@section('title', 'Payments')
@section('poll')
    data-poll="{{ route('superadmin.payments.json') }}" data-range="{{ $data['range'] ?? '7d' }}" data-query="{{ $data['query'] ?? '' }}" data-status="{{ $data['status'] ?? '' }}" data-page="{{ $data['page'] ?? 0 }}"
@endsection
@section('content')
    @php
        $range = $data['range'] ?? '7d';
        $query = $data['query'] ?? '';
        $status = $data['status'] ?? '';
    @endphp
    <div class="sa-page-head">
        <h1>Payments</h1>
        <a class="sa-btn sa-btn-small" href="{{ route('superadmin.payments.csv', request()->query()) }}">Export</a>
    </div>
    <form class="sa-filters" method="get" action="{{ route('superadmin.payments') }}">
        <input type="search" name="q" value="{{ $query }}" placeholder="Search Payment ID, Order ID..." aria-label="Search payments">
        <input type="hidden" name="range" value="{{ $range }}">
        <select name="status" aria-label="Status">
            <option value="">All statuses</option>
            @foreach (['waiting', 'confirming', 'confirmed', 'sending', 'partially_paid', 'finished', 'failed', 'refunded', 'expired'] as $option)
                <option value="{{ $option }}" @selected($status === $option)>{{ str_replace('_', ' ', ucfirst($option)) }}</option>
            @endforeach
        </select>
        <div class="sa-ranges">
            @foreach (['7d' => '7D', '1m' => '1M', '3m' => '3M'] as $key => $label)
                <a href="{{ route('superadmin.payments', ['range' => $key, 'q' => $query, 'status' => $status]) }}" @class(['is-active' => $range === $key])>{{ $label }}</a>
            @endforeach
        </div>
        <button type="submit" class="sa-btn sa-btn-small">Search</button>
    </form>
    <section class="sa-card">
        <div class="sa-table-wrap">
            <table class="sa-table">
                <thead>
                    <tr>
                        <th>Payment ID</th>
                        <th>Order ID</th>
                        <th>Original price</th>
                        <th>Amount sent / received</th>
                        <th>Status</th>
                        <th>Created / Last update</th>
                    </tr>
                </thead>
                <tbody data-payment-rows>
                    @forelse (($data['rows'] ?? []) as $row)
                        <tr data-open-payment="{{ $row['payment_id'] }}" tabindex="0">
                            <td>{{ $row['payment_id'] }}</td>
                            <td>{{ $row['order_id'] }}</td>
                            <td>{{ $row['price_amount'] }} {{ $row['price_currency'] }}</td>
                            <td>
                                <div>{{ $row['actually_paid'] !== '0' ? $row['actually_paid'] : $row['pay_amount'] }} {{ $row['pay_currency'] }}</div>
                                <div class="sa-muted">{{ $row['outcome_amount'] }} {{ $row['outcome_currency'] }}</div>
                            </td>
                            <td><span class="sa-status sa-status-{{ $row['payment_status'] }}">{{ ucfirst($row['payment_status']) }}</span></td>
                            <td>
                                <div>{{ $row['created_at'] }}</div>
                                <div class="sa-muted">{{ $row['updated_at'] }}</div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No payments in this range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if (($data['pages'] ?? 1) > 1)
            <nav class="sa-pager" aria-label="Pages">
                @for ($i = 0; $i < $data['pages']; $i++)
                    <a href="{{ route('superadmin.payments', ['range' => $range, 'q' => $query, 'status' => $status, 'page' => $i]) }}" @class(['is-active' => ($data['page'] ?? 0) === $i])>{{ $i + 1 }}</a>
                @endfor
            </nav>
        @endif
    </section>

    <dialog class="sa-dialog" id="payment-dialog">
        <form method="dialog">
            <header>
                <h2>Payment <span data-detail="payment_id"></span></h2>
                <button type="submit" class="sa-icon-btn" aria-label="Close">×</button>
            </header>
            <dl class="sa-detail" id="payment-detail"></dl>
        </form>
    </dialog>
@endsection
