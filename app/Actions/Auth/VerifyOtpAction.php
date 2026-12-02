<?php

namespace App\Actions\Auth;

use App\Enums\OtpResult;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

class VerifyOtpAction
{
    /**
     * Check an entered code against the stored hash.
     *
     * The attempt is counted before the code is checked, and a correct code is removed so it works only once.
     */
    public function __invoke(string $purpose, string $identifier, string $code): OtpResult
    {
        if (! RateLimiter::attempt("{$purpose}.verify:{$identifier}", 5, fn () => null, 300)) {
            return OtpResult::RateLimited;
        }

        $storedHash = Cache::get("{$purpose}.code:{$identifier}");

        if (! is_string($storedHash)) {
            return OtpResult::Expired;
        }

        if (! hash_equals($storedHash, hash('sha256', trim($code)))) {
            return OtpResult::Invalid;
        }

        Cache::forget("{$purpose}.code:{$identifier}");

        return OtpResult::Verified;
    }
}
