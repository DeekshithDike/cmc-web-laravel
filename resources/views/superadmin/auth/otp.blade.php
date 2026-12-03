@extends('layouts.superadmin-guest')
@section('title', 'Enter code')
@section('content')
    <h1>Enter the code</h1>
    <p class="sa-lead">We sent a 6-digit code to your email. It expires in 10 minutes.</p>
    @include('superadmin.partials.otp-form', [
        'verifyUrl' => route('superadmin.otp.submit'),
        'resendUrl' => route('superadmin.otp.resend'),
    ])
@endsection
