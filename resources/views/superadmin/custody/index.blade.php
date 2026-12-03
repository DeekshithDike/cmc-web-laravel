@extends('layouts.superadmin')
@section('title', 'Custody')
@section('poll')
    data-poll="{{ route('superadmin.custody.json') }}"
@endsection
@section('content')
    <div class="sa-page-head">
        <div>
            <h1>Custody</h1>
            <p class="sa-lead">Balances and movements from the NOWPayments custody account.</p>
        </div>
    </div>
    <div class="sa-custody">
        <section class="sa-card">
            <h2>Balances</h2>
            <ul class="sa-coins" data-coins>
                @forelse (($data['coins'] ?? []) as $coin)
                    <li>
                        <span class="sa-coin-badge">{{ $coin['badge'] }}</span>
                        <span>
                            <strong>{{ $coin['label'] }}</strong>
                            @if ($coin['network'] !== '')<em>{{ $coin['network'] }}</em>@endif
                        </span>
                        <span class="sa-coin-amt">
                            {{ $coin['amount'] }} {{ $coin['label'] }}
                            <small>~ {{ $coin['usd'] }} USD</small>
                        </span>
                    </li>
                @empty
                    <li>No custody coins yet.</li>
                @endforelse
            </ul>
            <h2>Transactions</h2>
            <div class="sa-table-wrap">
                <table class="sa-table">
                    <thead>
                        <tr><th>Type</th><th>Amount</th><th>Status</th><th>When</th></tr>
                    </thead>
                    <tbody data-tx>
                        @foreach (($data['payouts'] ?? []) as $row)
                            <tr>
                                <td>Withdraw {{ $row['currency'] }}</td>
                                <td>{{ $row['amount'] }}</td>
                                <td><span class="sa-status sa-status-{{ $row['status'] }}">{{ ucfirst($row['status']) }}</span></td>
                                <td>{{ $row['created_at'] }}</td>
                            </tr>
                        @endforeach
                        @foreach (($data['conversions'] ?? []) as $row)
                            <tr>
                                <td>Convert {{ strtoupper($row['from_currency']) }} → {{ strtoupper($row['to_currency']) }}</td>
                                <td>{{ $row['from_amount'] }}</td>
                                <td><span class="sa-status sa-status-{{ $row['status'] }}">{{ ucfirst($row['status']) }}</span></td>
                                <td>{{ $row['created_at'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="sa-card sa-actions">
            @php
                $openPanel = old('panel', 'topup');
                if (! in_array($openPanel, ['topup', 'withdraw', 'convert'], true)) {
                    $openPanel = 'topup';
                }
            @endphp
            <div class="sa-tabs" role="tablist">
                <button type="button" data-tab="topup" @class(['is-active' => $openPanel === 'topup'])>Top-up</button>
                <button type="button" data-tab="withdraw" @class(['is-active' => $openPanel === 'withdraw'])>Withdraw</button>
                <button type="button" data-tab="convert" @class(['is-active' => $openPanel === 'convert'])>Convert</button>
            </div>

            @if (!empty($topup))
                <div class="sa-result" data-topup-status="{{ $topup['payment_id'] }}">
                    <h3>Send {{ $topup['pay_amount'] }} {{ $topup['pay_currency'] }}</h3>
                    <p class="sa-address" id="deposit-address">{{ $topup['pay_address'] }}</p>
                    <button type="button" class="sa-btn sa-btn-small" data-copy="#deposit-address">Copy address</button>
                    @if (!empty($topup['payin_extra_id']))
                        <p>Memo: {{ $topup['payin_extra_id'] }}</p>
                    @endif
                    <p>Status: <span data-field="topup_status">{{ $topup['payment_status'] }}</span></p>
                    <div class="sa-qr">{!! $qr !!}</div>
                </div>
            @endif

            <form method="post" action="{{ route('superadmin.custody.topup') }}" class="sa-form" data-panel="topup" @if ($openPanel !== 'topup') hidden @endif>
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="panel" value="topup">
                <label>Coin
                    <input name="currency" value="{{ $openPanel === 'topup' ? old('currency', 'usdtbsc') : 'usdtbsc' }}" required>
                </label>
                <label>Amount
                    <input name="amount" value="{{ $openPanel === 'topup' ? old('amount') : '' }}" inputmode="decimal" required>
                </label>
                @if ($openPanel === 'topup')
                    @error('amount')<p class="sa-field-error">{{ $message }}</p>@enderror
                    @error('currency')<p class="sa-field-error">{{ $message }}</p>@enderror
                @endif
                <button type="submit" class="sa-btn">Create deposit address</button>
            </form>

            <form method="post" action="{{ route('superadmin.custody.withdraw') }}" class="sa-form" data-panel="withdraw" @if ($openPanel !== 'withdraw') hidden @endif>
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="panel" value="withdraw">
                <label>Coin
                    <input name="currency" value="{{ $openPanel === 'withdraw' ? old('currency', 'usdtbsc') : 'usdtbsc' }}" required>
                </label>
                <label>Amount to withdraw
                    <input name="amount" value="{{ $openPanel === 'withdraw' ? old('amount') : '' }}" inputmode="decimal" required>
                </label>
                <label>Wallet address
                    <input name="address" value="{{ $openPanel === 'withdraw' ? old('address') : '' }}" required autocomplete="off">
                </label>
                <label class="sa-check">
                    <input type="checkbox" name="confirmed" value="1" required>
                    I confirm this withdrawal to the address above.
                </label>
                <p class="sa-muted" data-quote></p>
                @if ($openPanel === 'withdraw')
                    @error('amount')<p class="sa-field-error">{{ $message }}</p>@enderror
                    @error('address')<p class="sa-field-error">{{ $message }}</p>@enderror
                    @error('currency')<p class="sa-field-error">{{ $message }}</p>@enderror
                @endif
                <button type="submit" class="sa-btn" @disabled(isset($data) && empty($data['withdraw_enabled']))>Withdraw to wallet</button>
                @if (isset($data) && empty($data['withdraw_enabled']))
                    <p class="sa-field-error">Withdraw stays off until NOWPAYMENTS_2FA_SECRET is set on the server.</p>
                @endif
            </form>

            <form method="post" action="{{ route('superadmin.custody.convert') }}" class="sa-form" data-panel="convert" @if ($openPanel !== 'convert') hidden @endif>
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="panel" value="convert">
                <label>From
                    <input name="from_currency" value="{{ $openPanel === 'convert' ? old('from_currency', 'usdtbsc') : 'usdtbsc' }}" required>
                </label>
                <label>To
                    <input name="to_currency" value="{{ $openPanel === 'convert' ? old('to_currency', 'usdttrc20') : 'usdttrc20' }}" required>
                </label>
                <label>Amount
                    <input name="amount" value="{{ $openPanel === 'convert' ? old('amount') : '' }}" inputmode="decimal" required>
                </label>
                @if ($openPanel === 'convert')
                    @error('amount')<p class="sa-field-error">{{ $message }}</p>@enderror
                    @error('from_currency')<p class="sa-field-error">{{ $message }}</p>@enderror
                    @error('to_currency')<p class="sa-field-error">{{ $message }}</p>@enderror
                @endif
                <label class="sa-check">
                    <input type="checkbox" name="confirmed" value="1" required>
                    I confirm this conversion.
                </label>
                <button type="submit" class="sa-btn">Convert</button>
            </form>

            @if (!empty($withdraw))
                <p class="sa-alert sa-alert-ok">Withdrawal batch {{ $withdraw['batch_id'] }} for {{ $withdraw['amount'] }} {{ $withdraw['currency'] }}.</p>
            @endif
            @if (!empty($convert))
                <p class="sa-alert sa-alert-ok">Conversion {{ $convert['id'] }} {{ $convert['amount'] }} {{ $convert['from_currency'] }} → {{ $convert['to_currency'] }}.</p>
            @endif
        </section>
    </div>
@endsection
