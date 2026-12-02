<?php

namespace Tests\Feature\Settings;

use App\Actions\Auth\SendOtpAction;
use App\Livewire\Auth\LoginWizard;
use App\Models\User;
use App\Notifications\EmailVerificationCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $this->actingAs($user = User::factory()->create());

        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_name_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertEquals('Test User', $user->refresh()->name);
    }

    public function test_changing_email_requires_a_code_sent_to_the_new_address(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user);

        $component = Livewire::test('pages::settings.profile')
            ->set('email', 'new@example.com')
            ->call('updateProfileInformation')
            ->assertHasNoErrors()
            ->assertSet('pendingEmail', 'new@example.com');

        $this->assertEquals('old@example.com', $user->refresh()->email);

        Notification::assertSentOnDemand(
            EmailVerificationCode::class,
            fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'new@example.com',
        );

        $component->set('emailCode', (string) $this->lastDeleteCode())
            ->call('confirmEmailChange')
            ->assertHasNoErrors()
            ->assertSet('pendingEmail', '');

        $user->refresh();

        $this->assertEquals('new@example.com', $user->email);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_wrong_code_does_not_change_email(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user);

        $component = Livewire::test('pages::settings.profile')
            ->set('email', 'new@example.com')
            ->call('updateProfileInformation');

        $code = $this->lastDeleteCode();

        $component->set('emailCode', $code === 999999 ? '100000' : (string) ($code + 1))
            ->call('confirmEmailChange')
            ->assertHasErrors('emailCode');

        $this->assertEquals('old@example.com', $user->refresh()->email);
    }

    public function test_an_email_nobody_proved_cannot_be_claimed_by_another_account(): void
    {
        Notification::fake();

        $attacker = User::factory()->create(['email' => 'attacker@example.com']);

        $this->actingAs($attacker);

        Livewire::test('pages::settings.profile')
            ->set('email', 'victim@example.com')
            ->call('updateProfileInformation');

        $this->assertFalse(User::where('email', 'victim@example.com')->exists());
    }

    public function test_email_taken_while_the_code_was_pending_is_not_saved(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user);

        $component = Livewire::test('pages::settings.profile')
            ->set('email', 'new@example.com')
            ->call('updateProfileInformation');

        User::factory()->create(['email' => 'new@example.com']);

        $component->set('emailCode', (string) $this->lastDeleteCode())
            ->call('confirmEmailChange')
            ->assertHasErrors('email');

        $this->assertEquals('old@example.com', $user->refresh()->email);
    }

    public function test_email_is_stored_in_lowercase_so_the_user_can_still_log_in(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->actingAs($user);

        $component = Livewire::test('pages::settings.profile')
            ->set('email', 'Test@Example.com')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $component->set('emailCode', (string) $this->lastDeleteCode())
            ->call('confirmEmailChange');

        $this->assertEquals('test@example.com', $user->refresh()->email);

        $this->post(route('logout'));

        $component = Livewire::test(LoginWizard::class)
            ->set('email', 'Test@Example.com')
            ->call('submitEmail');

        $component->set('code', (string) $this->lastDeleteCode())->call('verifyCode');

        $this->assertAuthenticatedAs($user);
    }

    public function test_email_must_be_unique_regardless_of_case(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs(User::factory()->create());

        Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', 'Taken@Example.com')
            ->call('updateProfileInformation')
            ->assertHasErrors(['email']);
    }

    public function test_email_verification_status_is_unchanged_when_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', $user->email)
            ->call('updateProfileInformation');

        $response->assertHasNoErrors();

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account_with_the_emailed_code(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->actingAs($user);

        $component = Livewire::test('pages::settings.delete-user-modal')
            ->call('sendCode')
            ->assertSet('codeSent', true);

        $component->set('code', (string) $this->lastDeleteCode())
            ->call('deleteUser')
            ->assertHasNoErrors()
            ->assertRedirect('/');

        $this->assertNull($user->fresh());
        $this->assertFalse(auth()->check());
    }

    public function test_wrong_code_does_not_delete_the_account(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->actingAs($user);

        $component = Livewire::test('pages::settings.delete-user-modal')->call('sendCode');

        $code = $this->lastDeleteCode();

        $component->set('code', $code === 999999 ? '100000' : (string) ($code + 1))
            ->call('deleteUser')
            ->assertHasErrors('code');

        $this->assertNotNull($user->fresh());
    }

    public function test_delete_before_sending_a_code_does_nothing(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.delete-user-modal')
            ->set('code', '123456')
            ->call('deleteUser');

        $this->assertNotNull($user->fresh());
        $this->assertTrue(auth()->check());
    }

    public function test_a_login_code_cannot_delete_the_account(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->actingAs($user);

        app(SendOtpAction::class)('auth', $user->email);
        $loginCode = $this->lastDeleteCode();

        Livewire::test('pages::settings.delete-user-modal')
            ->call('sendCode')
            ->set('code', (string) $loginCode)
            ->call('deleteUser');

        $this->assertNotNull($user->fresh());
    }

    private function lastDeleteCode(): int
    {
        $code = null;

        Notification::assertSentOnDemand(EmailVerificationCode::class, function (EmailVerificationCode $notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        return $code;
    }
}
