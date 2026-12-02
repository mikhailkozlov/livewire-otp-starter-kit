<?php

namespace Tests\Feature\Auth;

use App\Livewire\Auth\LoginWizard;
use App\Models\User;
use App\Notifications\EmailVerificationCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class LoginWizardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_login_screen_renders_the_wizard(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSeeLivewire(LoginWizard::class);
    }

    public function test_new_email_signs_up_and_redirects_to_the_personal_team_dashboard(): void
    {
        $component = Livewire::test(LoginWizard::class)
            ->set('email', 'new@example.test')
            ->call('submitEmail')
            ->assertSet('step', 2)
            ->set('code', (string) $this->lastCode())
            ->call('verifyCode')
            ->assertSet('step', 3)
            ->set('name', 'New Person')
            ->call('createAccount');

        $user = User::where('email', 'new@example.test')->firstOrFail();

        $component->assertRedirect(route('dashboard', ['current_team' => $user->personalTeam()->slug]));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_existing_email_logs_in_without_the_name_step(): void
    {
        $user = User::factory()->create(['email' => 'known@example.test']);

        Livewire::test(LoginWizard::class)
            ->set('email', 'known@example.test')
            ->call('submitEmail')
            ->set('code', (string) $this->lastCode())
            ->call('verifyCode')
            ->assertRedirect(route('dashboard', ['current_team' => $user->personalTeam()->slug]));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
    }

    public function test_mixed_case_email_logs_into_the_lowercase_account(): void
    {
        $user = User::factory()->create(['email' => 'foo@bar.test']);

        Livewire::test(LoginWizard::class)
            ->set('email', '  Foo@Bar.TEST ')
            ->call('submitEmail')
            ->assertSet('email', 'foo@bar.test')
            ->set('code', (string) $this->lastCode())
            ->call('verifyCode');

        $this->assertAuthenticatedAs($user);
    }

    public function test_step_two_heading_is_the_same_for_new_and_returning_emails(): void
    {
        User::factory()->create(['email' => 'known@example.test']);

        Livewire::test(LoginWizard::class)
            ->set('email', 'known@example.test')
            ->call('submitEmail')
            ->assertSee('Check your email');

        Livewire::test(LoginWizard::class)
            ->set('email', 'new@example.test')
            ->call('submitEmail')
            ->assertSee('Check your email');
    }

    public function test_wrong_code_shows_an_error_and_stays_on_step_two(): void
    {
        $component = Livewire::test(LoginWizard::class)
            ->set('email', 'new@example.test')
            ->call('submitEmail');

        $code = $this->lastCode();

        $component->set('code', $code === 999999 ? '100000' : (string) ($code + 1))
            ->call('verifyCode')
            ->assertHasErrors('code')
            ->assertSet('step', 2);

        $this->assertGuest();
    }

    public function test_expired_code_returns_to_step_one(): void
    {
        $component = Livewire::test(LoginWizard::class)
            ->set('email', 'new@example.test')
            ->call('submitEmail');

        $code = $this->lastCode();
        Cache::forget('auth.code:new@example.test');

        $component->set('code', (string) $code)
            ->call('verifyCode')
            ->assertHasErrors('code')
            ->assertSet('step', 1);
    }

    public function test_create_account_without_a_verified_code_creates_nobody(): void
    {
        Livewire::test(LoginWizard::class)
            ->set('email', 'new@example.test')
            ->call('submitEmail')
            ->set('name', 'Sneaky')
            ->call('createAccount')
            ->assertSet('step', 1);

        $this->assertSame(0, User::count());
        $this->assertGuest();
    }

    public function test_step_cannot_be_set_from_the_client(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(LoginWizard::class)->set('step', 3);
    }

    public function test_verified_email_cannot_be_set_from_the_client(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(LoginWizard::class)->set('verifiedEmail', 'victim@example.test');
    }

    public function test_it_redirects_to_the_intended_url(): void
    {
        $user = User::factory()->create(['email' => 'known@example.test']);

        session()->put('url.intended', url('/settings/profile'));

        Livewire::test(LoginWizard::class)
            ->set('email', 'known@example.test')
            ->call('submitEmail')
            ->set('code', (string) $this->lastCode())
            ->call('verifyCode')
            ->assertRedirect(url('/settings/profile'));
    }

    public function test_throttled_send_shows_an_error_and_stays_on_step_one(): void
    {
        foreach (range(1, 3) as $attempt) {
            RateLimiter::hit('auth.send:new@example.test', 3600);
        }

        Livewire::test(LoginWizard::class)
            ->set('email', 'new@example.test')
            ->call('submitEmail')
            ->assertHasErrors('email')
            ->assertSet('step', 1);
    }

    public function test_resend_replaces_the_code(): void
    {
        $component = Livewire::test(LoginWizard::class)
            ->set('email', 'new@example.test')
            ->call('submitEmail')
            ->call('resendCode')
            ->assertSet('step', 2);

        Notification::assertSentOnDemandTimes(EmailVerificationCode::class, 2);

        $component->set('code', (string) $this->lastCode())
            ->call('verifyCode')
            ->assertSet('step', 3);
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
