@extends('layouts.superadmin-guest')
@section('title', 'Sign in')
@section('content')
    <h1>Sign in</h1>
    <p class="sa-lead">Treasury access for the super admin account only.</p>
    <form method="post" action="{{ route('superadmin.login.submit') }}" class="sa-form">
        @csrf
        <label>
            Email
            <input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required>
        </label>
        @error('email')<p class="sa-field-error">{{ $message }}</p>@enderror
        <label>
            Password
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <button type="submit" class="sa-btn">Continue</button>
    </form>
@endsection
