<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

class LoginUserAction
{
    /**
     * Log the user in. This is the single place the app authenticates anyone.
     */
    public function __invoke(User $user, bool $remember = false): void
    {
        Auth::login($user, $remember);
    }
}
