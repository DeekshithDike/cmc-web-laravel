<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\Auth\SuperAdminLoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OtpController extends Controller
{
    public function __construct(private readonly SuperAdminLoginService $login) {}

    public function show(): View|RedirectResponse
    {
        if (auth('superadmin')->check()) {
            return redirect()->route('superadmin.dashboard');
        }

        if (! session()->has('superadmin_otp_challenge_id')) {
            return redirect()->route('superadmin.login');
        }

        return view('superadmin.auth.otp');
    }

    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:12'],
        ]);

        $this->login->complete($data['code']);

        return redirect()->route('superadmin.dashboard');
    }

    public function resend(): RedirectResponse
    {
        $result = $this->login->resend();
        if (! $result->ok) {
            $message = $result->reason === 'cooldown'
                ? 'Wait a minute before asking for another code.'
                : 'Invalid or expired code.';

            return back()->with('error', $message);
        }

        return back()->with('status', 'A new code was sent to your email.');
    }
}
