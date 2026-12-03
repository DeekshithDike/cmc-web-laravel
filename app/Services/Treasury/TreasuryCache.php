<?php

namespace App\Services\Treasury;

use Closure;
use Illuminate\Support\Facades\Cache;

class TreasuryCache
{
    private const INDEX = 'treasury.cache.keys';

    public function remember(string $key, int $seconds, Closure $callback): mixed
    {
        $cached = Cache::get($key);
        if ($cached !== null) {
            return $cached;
        }

        $lock = Cache::lock($key.'.lock', 15);
        try {
            $lock->block(8);
            $cached = Cache::get($key);
            if ($cached !== null) {
                return $cached;
            }

            $value = $callback();
            Cache::put($key, $value, now()->addSeconds($seconds));
            $this->track($key);

            return $value;
        } finally {
            $lock->release();
        }
    }

    public function forgetLists(): void
    {
        $keys = Cache::get(self::INDEX, []);
        if (! is_array($keys)) {
            return;
        }

        foreach (array_keys($keys) as $key) {
            if (! is_string($key) || str_starts_with($key, 'treasury.estimate.')) {
                continue;
            }
            Cache::forget($key);
        }

        Cache::forget(self::INDEX);
    }

    private function track(string $key): void
    {
        $keys = Cache::get(self::INDEX, []);
        if (! is_array($keys)) {
            $keys = [];
        }
        $keys[$key] = true;
        Cache::forever(self::INDEX, $keys);
    }
}
