<?php

namespace App\Actions\Auth;

use App\Actions\Teams\CreateTeam;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RegisterUserAction
{
    public function __construct(private CreateTeam $createTeam)
    {
        //
    }

    /**
     * Create a user whose email has already been proven with a one-time code.
     */
    public function __invoke(string $name, string $email): User
    {
        $user = DB::transaction(function () use ($name, $email) {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Str::random(64),
                'email_verified_at' => now(),
            ]);

            $this->createTeam->handle($user, $user->name."'s Team", isPersonal: true);

            return $user;
        });

        event(new Registered($user));

        return $user;
    }
}
