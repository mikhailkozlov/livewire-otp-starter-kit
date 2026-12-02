<?php

namespace Tests\Feature\Auth;

use App\Actions\Auth\LoginUserAction;
use App\Actions\Auth\RegisterUserAction;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegisterUserActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_verified_user_with_a_personal_team(): void
    {
        $user = app(RegisterUserAction::class)('Ada Lovelace', 'ada@example.test');

        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('ada@example.test', $user->email);
        $this->assertSame("Ada Lovelace's Team", $user->personalTeam()->name);
    }

    public function test_it_fires_the_registered_event(): void
    {
        Event::fake([Registered::class]);

        app(RegisterUserAction::class)('Ada Lovelace', 'ada@example.test');

        Event::assertDispatched(Registered::class);
    }

    public function test_it_does_not_send_a_verification_email(): void
    {
        Notification::fake();

        $user = app(RegisterUserAction::class)('Ada Lovelace', 'ada@example.test');

        Notification::assertNotSentTo($user, VerifyEmail::class);
    }

    public function test_login_action_authenticates_the_user(): void
    {
        $user = app(RegisterUserAction::class)('Ada Lovelace', 'ada@example.test');

        app(LoginUserAction::class)($user);

        $this->assertAuthenticatedAs($user);
    }
}
