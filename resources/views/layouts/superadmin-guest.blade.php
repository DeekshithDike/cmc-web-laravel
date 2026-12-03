<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Sign in') — {{ config('citymax.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('branding/favicon-32.png') }}">
    <link rel="stylesheet" href="{{ asset('superadmin/app.css') }}">
</head>
<body class="sa-guest">
    <div class="sa-guest-grid">
        <section class="sa-guest-main">
            <a class="sa-brand" href="{{ route('superadmin.login') }}">{{ config('citymax.name') }}</a>
            @yield('content')
        </section>
        <aside class="sa-guest-hero" aria-hidden="true">
            <div class="sa-hero-mark">CMC</div>
            <p>Meet crypto payments —<br><strong>fast, secure, borderless</strong></p>
        </aside>
    </div>
</body>
</html>
