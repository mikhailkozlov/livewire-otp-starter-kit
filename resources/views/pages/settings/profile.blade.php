<?php

use App\Actions\Auth\SendOtpAction;
use App\Actions\Auth\VerifyOtpAction;
use App\Concerns\ProfileValidationRules;
use App\Enums\OtpResult;
use App\Models\User;
/* @chisel-email-verification */
use Illuminate\Contracts\Auth\MustVerifyEmail;
/* @end-chisel-email-verification */
use Flux\Flux;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profile settings')] class extends Component {
    use ProfileValidationRules;

    public string $name = '';
    public string $email = '';

    /**
     * A new email waiting for its code. It is saved only once that code is entered.
     */
    #[Locked]
    public string $pendingEmail = '';

    public string $emailCode = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    /**
     * Update the profile information for the currently authenticated user.
     *
     * A new email is not saved here: a code is sent to it first, so nobody can claim an address they don't own.
     */
    public function updateProfileInformation(SendOtpAction $sendOtp): void
    {
        $user = Auth::user();

        if (config('fortify.lowercase_usernames')) {
            $this->email = Str::lower($this->email);
        }

        $validated = $this->validate($this->profileRules($user->id));

        $user->update(['name' => $validated['name']]);

        if ($validated['email'] !== $user->email) {
            try {
                $sendOtp('change-email', $validated['email'], request()->ip());
            } catch (ThrottleRequestsException) {
                $this->addError('email', __('Too many codes requested. Please try again in an hour.'));

                return;
            }

            $this->pendingEmail = $validated['email'];
            $this->emailCode = '';

            return;
        }

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }

    /**
     * Save the pending email once the code sent to it is confirmed.
     */
    public function confirmEmailChange(VerifyOtpAction $verifyOtp): void
    {
        if ($this->pendingEmail === '') {
            return;
        }

        $result = $verifyOtp('change-email', $this->pendingEmail, $this->emailCode);

        if ($result !== OtpResult::Verified) {
            $this->addError('emailCode', match ($result) {
                OtpResult::RateLimited => __('Too many attempts. Please wait 5 minutes and request a new code.'),
                OtpResult::Expired => __('Your verification code has expired. Please request a new one.'),
                default => __('The verification code is incorrect.'),
            });

            return;
        }

        if (User::where('email', $this->pendingEmail)->whereKeyNot(Auth::id())->exists()) {
            $this->addError('email', __('The email has already been taken.'));
            $this->cancelEmailChange();

            return;
        }

        Auth::user()->forceFill([
            'email' => $this->pendingEmail,
            'email_verified_at' => now(),
        ])->save();

        $this->email = $this->pendingEmail;
        $this->pendingEmail = '';
        $this->emailCode = '';

        Flux::toast(variant: 'success', text: __('Email updated.'));
    }

    /**
     * Drop the pending email change.
     */
    public function cancelEmailChange(): void
    {
        $this->pendingEmail = '';
        $this->emailCode = '';
        $this->email = Auth::user()->email;
        $this->resetErrorBag(['emailCode']);
    }

    /* @chisel-email-verification */
    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return ! Auth::user() instanceof MustVerifyEmail
            || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }
    /* @end-chisel-email-verification */
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Profile settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Profile')" :subheading="__('Update your name and email address')">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            <div>
                <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />

                @if ($pendingEmail !== '')
                    <div class="mt-4 space-y-3">
                        <flux:text>{{ __('Enter the 6-digit code we sent to :email to change your email.', ['email' => $pendingEmail]) }}</flux:text>
                        <div class="flex items-center gap-4">
                            <flux:otp wire:model="emailCode" length="6" :label="__('Verification code')" label:sr-only />
                            <flux:button type="button" wire:click="confirmEmailChange" data-test="confirm-email-change-button">{{ __('Confirm') }}</flux:button>
                            <flux:link as="button" type="button" wire:click="cancelEmailChange" class="text-sm">{{ __('Cancel') }}</flux:link>
                        </div>
                        @error('emailCode')
                            <flux:text class="text-sm text-red-600 dark:text-red-400">{{ $message }}</flux:text>
                        @enderror
                    </div>
                @endif

                {{-- @chisel-email-verification --}}
                @if ($this->hasUnverifiedEmail)
                    <div>
                        <flux:text class="mt-4">
                            {{ __('Your email address is unverified.') }}

                            <flux:link class="text-sm cursor-pointer" wire:click.prevent="resendVerificationNotification">
                                {{ __('Click here to re-send the verification email.') }}
                            </flux:link>
                        </flux:text>

                        @if (session('status') === 'verification-link-sent')
                            <flux:text class="mt-2 font-medium !dark:text-green-400 !text-green-600">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </flux:text>
                        @endif
                    </div>
                @endif
                {{-- @end-chisel-email-verification --}}
            </div>

            <div class="flex items-center gap-4">
                <div class="flex items-center justify-end">
                    <flux:button variant="primary" type="submit" class="w-full" data-test="update-profile-button">
                        {{ __('Save') }}
                    </flux:button>
                </div>

            </div>
        </form>

        {{-- @chisel-email-verification --}}
        @if ($this->showDeleteUser)
        {{-- @end-chisel-email-verification --}}
            <livewire:pages::settings.delete-user-form />
        {{-- @chisel-email-verification --}}
        @endif
        {{-- @end-chisel-email-verification --}}
    </x-pages::settings.layout>
</section>
