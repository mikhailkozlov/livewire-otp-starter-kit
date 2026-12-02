<?php

namespace App\Livewire\Auth;

use App\Actions\Auth\LoginUserAction;
use App\Actions\Auth\RegisterUserAction;
use App\Actions\Auth\SendOtpAction;
use App\Actions\Auth\VerifyOtpAction;
use App\Concerns\ProfileValidationRules;
use App\Enums\OtpResult;
use App\Http\Responses\Concerns\RedirectsToCurrentTeam;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Locked;
use Livewire\Component;

class LoginWizard extends Component
{
    use ProfileValidationRules, RedirectsToCurrentTeam;

    /**
     * The current step: 1 (email), 2 (code) or 3 (name, new users only).
     */
    #[Locked]
    public int $step = 1;

    #[Locked]
    public bool $isNewUser = false;

    /**
     * The email that a correct code was entered for. Only this email can be registered.
     */
    #[Locked]
    public string $verifiedEmail = '';

    public string $email = '';

    public string $code = '';

    public string $name = '';

    public bool $rememberMe = false;

    /**
     * Validate the email and send it a one-time code.
     */
    public function submitEmail(SendOtpAction $sendOtp): void
    {
        $this->email = Str::lower(trim($this->email));

        $this->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        try {
            $sendOtp('auth', $this->email, request()->ip());
        } catch (ThrottleRequestsException) {
            $this->addError('email', __('Too many codes requested. Please try again in an hour.'));

            return;
        }

        $this->isNewUser = ! User::where('email', $this->email)->exists();
        $this->verifiedEmail = '';
        $this->code = '';
        $this->step = 2;
    }

    /**
     * Check the code, then log in an existing user or move a new one to the name step.
     */
    public function verifyCode(VerifyOtpAction $verifyOtp, LoginUserAction $loginUser): void
    {
        if ($this->step !== 2) {
            return;
        }

        $result = $verifyOtp('auth', $this->email, $this->code);

        if ($result === OtpResult::RateLimited) {
            $this->addError('code', __('Too many attempts. Please wait 5 minutes and request a new code.'));

            return;
        }

        if ($result === OtpResult::Expired) {
            $this->step = 1;
            $this->code = '';
            $this->addError('code', __('Your verification code has expired. Please request a new one.'));

            return;
        }

        if ($result === OtpResult::Invalid) {
            $this->addError('code', __('The verification code is incorrect.'));

            return;
        }

        if ($this->isNewUser) {
            $this->verifiedEmail = $this->email;
            $this->step = 3;

            return;
        }

        $user = User::where('email', $this->email)->firstOrFail();

        $loginUser($user, $this->rememberMe);

        $this->redirectAfterLogin();
    }

    /**
     * Send a fresh code to the same email.
     */
    public function resendCode(SendOtpAction $sendOtp): void
    {
        if ($this->step !== 2) {
            return;
        }

        $this->resetErrorBag();
        $this->submitEmail($sendOtp);
    }

    /**
     * Go back to the email step.
     */
    public function backToEmail(): void
    {
        $this->step = 1;
        $this->code = '';
        $this->verifiedEmail = '';
        $this->resetErrorBag();
    }

    /**
     * Create the account for the verified email and log the new user in.
     */
    public function createAccount(RegisterUserAction $registerUser, LoginUserAction $loginUser): void
    {
        if ($this->verifiedEmail === '') {
            $this->step = 1;

            return;
        }

        $validated = $this->validate(['name' => $this->nameRules()]);

        $user = User::where('email', $this->verifiedEmail)->first()
            ?? $registerUser(name: $validated['name'], email: $this->verifiedEmail);

        $loginUser($user, $this->rememberMe);

        $this->redirectAfterLogin();
    }

    public function render(): View
    {
        return view('livewire.auth.login-wizard');
    }

    /**
     * Send the user where they were going, or to their current team's dashboard.
     */
    private function redirectAfterLogin(): void
    {
        $path = $this->redirectPathForCurrentTeam(request(), Fortify::redirects('login'));

        $this->redirect(redirect()->intended($path)->getTargetUrl());
    }
}
