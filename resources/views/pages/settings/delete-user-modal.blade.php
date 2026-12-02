<?php

use App\Actions\Auth\SendOtpAction;
use App\Actions\Auth\VerifyOtpAction;
use App\Enums\OtpResult;
use App\Livewire\Actions\Logout;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public bool $codeSent = false;

    public string $code = '';

    /**
     * Email a code the user must enter to delete their account.
     */
    public function sendCode(SendOtpAction $sendOtp): void
    {
        $this->resetErrorBag();
        $this->code = '';

        try {
            $sendOtp('delete-account', Auth::user()->email, request()->ip());
        } catch (ThrottleRequestsException) {
            $this->addError('code', __('Too many codes requested. Please try again in an hour.'));

            return;
        }

        $this->codeSent = true;
    }

    /**
     * Delete the currently authenticated user once the emailed code is confirmed.
     */
    public function deleteUser(VerifyOtpAction $verifyOtp, Logout $logout): void
    {
        if (! $this->codeSent) {
            return;
        }

        $result = $verifyOtp('delete-account', Auth::user()->email, $this->code);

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

        tap(Auth::user(), $logout(...))->delete();

        $this->redirect('/', navigate: true);
    }
}; ?>

<flux:modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable class="max-w-lg">
    <form method="POST" wire:submit="deleteUser" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('Are you sure you want to delete your account?') }}</flux:heading>

            <flux:subheading>
                {{ __('Once your account is deleted, all of its resources and data will be permanently deleted. We\'ll email you a code to confirm you would like to permanently delete your account.') }}
            </flux:subheading>
        </div>

        @if ($codeSent)
            <div class="flex flex-col items-center gap-2">
                <flux:text>{{ __('We sent a 6-digit code to :email', ['email' => auth()->user()->email]) }}</flux:text>
                <flux:otp wire:model="code" length="6" :label="__('Verification code')" label:sr-only />
            </div>
        @endif

        @error('code')
            <flux:text class="text-center text-sm text-red-600 dark:text-red-400">{{ $message }}</flux:text>
        @enderror

        <div class="flex justify-end space-x-2 rtl:space-x-reverse">
            <flux:modal.close>
                <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>

            @if ($codeSent)
                <flux:button variant="danger" type="submit" data-test="confirm-delete-user-button">
                    {{ __('Delete account') }}
                </flux:button>
            @else
                <flux:button variant="danger" type="button" wire:click="sendCode" data-test="send-delete-code-button">
                    {{ __('Email me a code') }}
                </flux:button>
            @endif
        </div>
    </form>
</flux:modal>
