<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\Auth\SuperAdminLoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function __construct(private readonly SuperAdminLoginService $login) {}

    public function show(): View|RedirectResponse
    {
        if (auth('superadmin')->check()) {
            return redirect()->route('superadmin.dashboard');
        }

        return view('superadmin.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $this->login->begin($credentials['email'], $credentials['password']);

        return redirect()->route('superadmin.otp');
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->login->logout();

        return redirect()->route('superadmin.login');
    }
}
