<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Treasury') — {{ config('citymax.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('branding/favicon-32.png') }}">
    <link rel="stylesheet" href="{{ asset('superadmin/app.css') }}">
</head>
<body class="sa-app">
    @php
        $headerBalance = $data['balance_usd'] ?? $data['total_usd'] ?? null;
        $nav = [
            ['route' => 'superadmin.dashboard', 'label' => 'Dashboard', 'match' => 'superadmin.dashboard'],
            ['route' => 'superadmin.payments', 'label' => 'Payments history', 'match' => 'superadmin.payments*'],
            ['route' => 'superadmin.custody', 'label' => 'Custody', 'match' => 'superadmin.custody*'],
        ];
    @endphp
    <div class="sa-shell">
        <div class="sa-backdrop" data-nav-close hidden></div>
        <aside class="sa-sidebar" id="sa-sidebar">
            <a class="sa-brand" href="{{ route('superadmin.dashboard') }}">{{ config('citymax.name') }}</a>
            <nav class="sa-nav" aria-label="Treasury">
                @foreach ($nav as $item)
                    <a href="{{ route($item['route']) }}" @class(['is-active' => request()->routeIs($item['match'])])>{{ $item['label'] }}</a>
                @endforeach
            </nav>
            <form method="post" action="{{ route('superadmin.logout') }}" class="sa-logout">
                @csrf
                <button type="submit">Sign out</button>
            </form>
        </aside>
        <div class="sa-main">
            <header class="sa-topbar">
                <button type="button" class="sa-menu" data-nav-open aria-controls="sa-sidebar" aria-expanded="false">Menu</button>
                <div class="sa-balance">
                    Balance: ~ <span data-field="header_balance">{{ $headerBalance !== null ? number_format((float) $headerBalance, 2) : '—' }}</span> USD
                    <button type="button" class="sa-icon-btn" data-refresh aria-label="Refresh">↻</button>
                </div>
                <div class="sa-account">{{ auth('superadmin')->user()->name ?? 'Super Admin' }}</div>
            </header>
            <main class="sa-content" @yield('poll')>
                @if (session('status'))
                    <p class="sa-alert sa-alert-ok" role="status">{{ session('status') }}</p>
                @endif
                @if (session('error'))
                    <p class="sa-alert sa-alert-bad" role="alert">{{ session('error') }}</p>
                @endif
                @if (!empty($error))
                    <p class="sa-alert sa-alert-bad" role="alert">{{ $error }}</p>
                @endif
                @yield('content')
            </main>
        </div>
    </div>
    <script src="{{ asset('superadmin/panel.js') }}" defer></script>
</body>
</html>
