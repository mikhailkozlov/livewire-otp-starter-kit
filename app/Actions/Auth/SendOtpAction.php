<?php

namespace App\Actions\Auth;

use App\Notifications\EmailVerificationCode;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

class SendOtpAction
{
    /**
     * Generate a one-time code for the identifier, store its hash and email it.
     *
     * A new send replaces any earlier code, so only the latest email works.
     *
     * @throws ThrottleRequestsException
     */
    public function __invoke(string $purpose, string $identifier, ?string $ipAddress = null): void
    {
        if ($ipAddress !== null && ! RateLimiter::attempt("{$purpose}.send-ip:{$ipAddress}", 10, fn () => null, 3600)) {
            throw new ThrottleRequestsException;
        }

        if (! RateLimiter::attempt("{$purpose}.send:{$identifier}", 3, fn () => null, 3600)) {
            throw new ThrottleRequestsException;
        }

        $code = random_int(100000, 999999);

        Cache::put("{$purpose}.code:{$identifier}", hash('sha256', (string) $code), now()->addMinutes(10));

        Notification::route('mail', $identifier)->notify(new EmailVerificationCode($code));
    }
}
