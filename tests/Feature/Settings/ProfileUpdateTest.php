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

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', 'test@example.com')
            ->call('updateProfileInformation');

        $response->assertHasNoErrors();

        $user->refresh();

        $this->assertEquals('Test User', $user->name);
        $this->assertEquals('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_is_stored_in_lowercase_so_the_user_can_still_log_in(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', 'Test@Example.com')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertEquals('test@example.com', $user->refresh()->email);

        $this->post(route('logout'));

        Notification::fake();

        $component = Livewire::test(LoginWizard::class)
            ->set('email', 'Test@Example.com')
            ->call('submitEmail');

        Notification::assertSentOnDemand(EmailVerificationCode::class, function (EmailVerificationCode $notification) use ($component) {
            $component->set('code', (string) $notification->code)->call('verifyCode');

            return true;
        });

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
