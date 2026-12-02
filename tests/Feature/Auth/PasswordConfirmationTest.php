<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\EmailVerificationCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_confirm_screen_offers_an_emailed_code(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('password.confirm'))
            ->assertOk()
            ->assertSee('Confirm it\'s you')
            ->assertSee('Email me a code')
            ->assertDontSee('Password');
    }

    public function test_correct_code_confirms_and_redirects_to_the_intended_url(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);
        session()->put('url.intended', url('/settings/security'));

        $component = Livewire::test('auth.confirm-with-code')
            ->call('sendCode')
            ->assertSet('codeSent', true);

        $component->set('code', (string) $this->lastCode())
            ->call('confirm')
            ->assertHasNoErrors()
            ->assertRedirect(url('/settings/security'));

        $this->assertNotNull(session('auth.password_confirmed_at'));
    }

    public function test_wrong_code_does_not_confirm(): void
    {
        $this->actingAs(User::factory()->create());

        $component = Livewire::test('auth.confirm-with-code')->call('sendCode');

        $code = $this->lastCode();

        $component->set('code', $code === 999999 ? '100000' : (string) ($code + 1))
            ->call('confirm')
            ->assertHasErrors('code');

        $this->assertNull(session('auth.password_confirmed_at'));
    }

    public function test_a_code_sent_for_another_user_does_not_confirm(): void
    {
        $otherUser = User::factory()->create();

        $this->actingAs($otherUser);
        Livewire::test('auth.confirm-with-code')->call('sendCode');
        $otherUsersCode = $this->lastCode();

        $this->actingAs(User::factory()->create());

        Livewire::test('auth.confirm-with-code')
            ->call('sendCode')
            ->set('code', (string) $otherUsersCode)
            ->call('confirm')
            ->assertHasErrors('code');

        $this->assertNull(session('auth.password_confirmed_at'));
    }

    public function test_posting_a_password_never_confirms(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('password.confirm.store'), ['password' => 'password'])
            ->assertSessionHasErrors();

        $this->assertNull(session('auth.password_confirmed_at'));
    }

    private function lastCode(): int
    {
        $code = null;

        Notification::assertSentOnDemand(EmailVerificationCode::class, function (EmailVerificationCode $notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        return $code;
    }
}
