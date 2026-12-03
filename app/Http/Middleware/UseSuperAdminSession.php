<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UseSuperAdminSession
{
    private static ?string $defaultCookie = null;

    private static ?string $defaultPath = null;

    public function handle(Request $request, Closure $next): Response
    {
        if (self::$defaultCookie === null) {
            self::$defaultCookie = (string) config('session.cookie');
            self::$defaultPath = (string) config('session.path');
        }

        if ($request->is('account.nowpayments.io') || $request->is('account.nowpayments.io/*')) {
            config([
                'session.cookie' => 'cmc-superadmin-session',
                'session.path' => '/account.nowpayments.io',
            ]);
        } else {
            config([
                'session.cookie' => self::$defaultCookie,
                'session.path' => self::$defaultPath,
            ]);
        }

        $this->retargetSessionStore($request);

        return $next($request);
    }

    private function retargetSessionStore(Request $request): void
    {
        $manager = app('session');
        $drivers = (new \ReflectionProperty($manager, 'drivers'))->getValue($manager);
        $driverName = (string) config('session.driver');
        $store = $drivers[$driverName] ?? null;
        if (! $store instanceof \Illuminate\Session\Store) {
            return;
        }

        $cookieName = (string) config('session.cookie');
        if ($store->getName() === $cookieName) {
            return;
        }

        $store->setName($cookieName);
        $cookieId = $request->cookies->get($cookieName);
        $store->setId(is_string($cookieId) && $cookieId !== '' ? $cookieId : \Illuminate\Support\Str::random(40));

        $attributes = new \ReflectionProperty($store, 'attributes');
        $attributes->setValue($store, []);
        $started = new \ReflectionProperty($store, 'started');
        $started->setValue($store, false);

        foreach (['web', 'admin', 'customer', 'superadmin'] as $guardName) {
            $guard = app('auth')->guard($guardName);
            if (! $guard instanceof \Illuminate\Auth\SessionGuard) {
                continue;
            }
            (new \ReflectionProperty($guard, 'user'))->setValue($guard, null);
            (new \ReflectionProperty($guard, 'loggedOut'))->setValue($guard, false);
        }
    }
}
