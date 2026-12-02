<div class="flex flex-col gap-6">
    @if ($step === 1)
        <form wire:submit="submitEmail" class="flex flex-col gap-6">
            <flux:input
                wire:model="email"
                :label="__('Email address')"
                type="email"
                required
                autofocus
                autocomplete="email"
                placeholder="email@example.com"
            />

            @error('code')
                <flux:text class="text-sm text-red-600 dark:text-red-400">{{ $message }}</flux:text>
            @enderror

            <flux:checkbox wire:model="rememberMe" :label="__('Remember me')" />

            <flux:button variant="primary" type="submit" class="w-full" data-test="continue-button">
                {{ __('Continue') }}
            </flux:button>
        </form>
    @elseif ($step === 2)
        <form wire:submit="verifyCode" class="flex flex-col gap-6">
            <div class="text-center">
                <flux:heading size="lg">{{ __('Check your email') }}</flux:heading>
                <flux:text class="mt-2">{{ __('We sent a 6-digit code to :email', ['email' => $email]) }}</flux:text>
            </div>

            <div class="flex justify-center">
                <flux:otp wire:model="code" length="6" submit="auto" :label="__('Verification code')" label:sr-only />
            </div>

            @error('code')
                <flux:text class="text-center text-sm text-red-600 dark:text-red-400">{{ $message }}</flux:text>
            @enderror

            <flux:button variant="primary" type="submit" class="w-full" data-test="verify-code-button">
                {{ __('Continue') }}
            </flux:button>

            <div class="flex justify-between text-sm">
                <flux:link as="button" type="button" wire:click="resendCode">{{ __('Resend code') }}</flux:link>
                <flux:link as="button" type="button" wire:click="backToEmail">{{ __('Use a different email') }}</flux:link>
            </div>
        </form>
    @else
        <form wire:submit="createAccount" class="flex flex-col gap-6">
            <div class="text-center">
                <flux:heading size="lg">{{ __('Create your account') }}</flux:heading>
                <flux:text class="mt-2">{{ __('Your email :email is verified.', ['email' => $verifiedEmail]) }}</flux:text>
            </div>

            <flux:input
                wire:model="name"
                :label="__('Full name')"
                type="text"
                required
                autofocus
                autocomplete="name"
                :placeholder="__('Full name')"
            />

            <flux:button variant="primary" type="submit" class="w-full" data-test="create-account-button">
                {{ __('Create account') }}
            </flux:button>

            <flux:text class="text-center text-xs">
                {{ __('By creating an account, you agree to our Terms of Service and Privacy Policy.') }}
            </flux:text>
        </form>
    @endif
</div>
