<?php

use App\Actions\Auth\SendOtpAction;
use App\Actions\Auth\VerifyOtpAction;
use App\Enums\OtpResult;
use App\Http\Responses\Concerns\RedirectsToCurrentTeam;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    use RedirectsToCurrentTeam;

    #[Locked]
    public bool $codeSent = false;

    public string $code = '';

    /**
     * Email a confirmation code to the signed-in user.
     */
    public function sendCode(SendOtpAction $sendOtp): void
    {
        $this->resetErrorBag();
        $this->code = '';

        try {
            $sendOtp('confirm', auth()->user()->email, request()->ip());
        } catch (ThrottleRequestsException) {
            $this->addError('code', __('Too many codes requested. Please try again in an hour.'));

            return;
        }

        $this->codeSent = true;
    }

    /**
     * Check the code and mark the session as recently confirmed.
     */
    public function confirm(VerifyOtpAction $verifyOtp): void
    {
        if (! $this->codeSent) {
            return;
        }

        $result = $verifyOtp('confirm', auth()->user()->email, $this->code);

        if ($result !== OtpResult::Verified) {
            $this->addError('code', match ($result) {
                OtpResult::RateLimited => __('Too many attempts. Please wait 5 minutes and request a new code.'),
                OtpResult::Expired => __('Your verification code has expired. Please request a new one.'),
                default => __('The verification code is incorrect.'),
            });

            if ($result === OtpResult::Expired) {
                $this->codeSent = false;
            }

            return;
        }

        session()->passwordConfirmed();

        $path = $this->redirectPathForCurrentTeam(request(), Fortify::redirects('password-confirmation'));

        $this->redirect(redirect()->intended($path)->getTargetUrl());
    }
}; ?>

<div class="flex flex-col gap-6">
    @if (! $codeSent)
        <flux:button wire:click="sendCode" variant="primary" class="w-full" data-test="send-confirm-code-button">
            {{ __('Email me a code') }}
        </flux:button>

        @error('code')
            <flux:text class="text-center text-sm text-red-600 dark:text-red-400">{{ $message }}</flux:text>
        @enderror
    @else
        <form wire:submit="confirm" class="flex flex-col gap-6">
            <flux:text class="text-center">{{ __('We sent a 6-digit code to :email', ['email' => auth()->user()->email]) }}</flux:text>

            <div class="flex justify-center">
                <flux:otp wire:model="code" length="6" submit="auto" :label="__('Verification code')" label:sr-only />
            </div>

            @error('code')
                <flux:text class="text-center text-sm text-red-600 dark:text-red-400">{{ $message }}</flux:text>
            @enderror

            <flux:button variant="primary" type="submit" class="w-full" data-test="confirm-code-button">
                {{ __('Confirm') }}
            </flux:button>

            <flux:link as="button" type="button" wire:click="sendCode" class="text-center text-sm">{{ __('Resend code') }}</flux:link>
        </form>
    @endif
</div>
