# Email-Code Authentication: Implementation Plan

Dec 2, 2026

One screen handles both sign-up and login: the user enters an email, we email a 6-digit code, and a correct code either logs them in or (for a new email) asks for a name and creates an account already marked verified. There are no passwords anywhere. This plan describes an implementation (Laravel 13, Livewire 4, Flux UI, Fortify) so another team can build the same.

## At a glance

&#91;embedded content: login wizard · 3 steps, 2 decisions\]

The same three steps serve sign-up and login; only a new email reaches step 3. An expired code sends the user back to step 1.

## Prerequisites

No new tables. Codes and throttle counters live in the cache, so nothing is migrated beyond the standard `users` table.

| Piece | What it needs |
| --- | --- |
| Packages | `livewire/livewire` 4, `livewire/flux` (for `flux:otp`), `laravel/fortify` (only for the `/login` view, logout and the `verified` middleware). Activity logging via `spatie/laravel-activitylog` is optional. |
| `users` table | Standard Laravel columns: `name`, `email` (unique), `email_verified_at` (nullable timestamp), `password`, `remember_token`. Keep `password` — it gets a random value nobody ever sees. |
| `User` model | `implements MustVerifyEmail`; `email_verified_at` must be mass-assignable (in `#[Fillable]` or `$fillable`) and cast to `datetime`; `password` cast to `hashed`. |
| Cache | A store shared by every app instance (database or Redis). The `array` or a per-server `file` store breaks login when the send and the verify land on different servers. |
| Mail | Any working mailer. Use the `log` mailer locally, or Herd/Mailpit to read codes. |

Fortify config keeps only `Features::emailVerification()` in `features`. Registration, password reset and 2FA are left out on purpose: nothing in the app authenticates with a password.

## Step 1 — OTP actions

Two invokable action classes and an enum do all the code work. Both take a `$purpose` string (we pass `'auth'`) that namespaces the cache and throttle keys, so the same actions can serve other flows later without codes colliding.

| Key | Holds | Lifetime |
| --- | --- | --- |
| `auth.code:{email}` | the 6-digit code (int) | 10 minutes |
| `auth.send:{email}` | send counter | 3 per hour |
| `auth.verify:{email}` | verify-attempt counter | 5 per 5 minutes |

`app/Enums/OtpResult.php`

```php
enum OtpResult
{
    case Verified;
    case Expired;
    case Invalid;
    case RateLimited;
}
```

`app/Actions/Auth/SendOtpAction.php` — throttles, generates, stores, emails. A new send overwrites any earlier code, so only the latest email works.

```php
class SendOtpAction
{
    public function __invoke(string $purpose, string $identifier): void
    {
        if (! RateLimiter::attempt("$purpose.send:$identifier", 3, fn () => null, 3600)) {
            throw new ThrottleRequestsException;
        }

        $code = random_int(100000, 999999);

        Cache::put("$purpose.code:$identifier", $code, now()->addMinutes(10));

        Notification::route('mail', $identifier)
            ->notify(new EmailVerificationCode($code));
    }
}
```

`app/Actions/Auth/VerifyOtpAction.php` — the attempt is counted before the code is checked, and a correct code is deleted so it works once.

```php
class VerifyOtpAction
{
    public function __invoke(string $purpose, string $identifier, string $code): OtpResult
    {
        if (! RateLimiter::attempt("$purpose.verify:$identifier", 5, fn () => null, 300)) {
            return OtpResult::RateLimited;
        }

        $storedCode = Cache::get("$purpose.code:$identifier");

        if ($storedCode === null) {
            return OtpResult::Expired;
        }

        if ((int) $code !== $storedCode) {
            return OtpResult::Invalid;
        }

        Cache::forget("$purpose.code:$identifier");

        return OtpResult::Verified;
    }
}
```

Our `SendOtpAction` also takes optional `$notifyEmail` and `$notifiable` arguments, used by other flows to send to an existing user. The login flow needs neither.

## Step 2 — The code email

A plain `MailMessage` notification, sent on demand because the recipient may not have an account yet. Put the code in the subject line so it shows in inbox previews and mobile notifications. It is sent synchronously (no `ShouldQueue`) so the code arrives while the user waits on step 2.

`app/Notifications/EmailVerificationCode.php`

```php
class EmailVerificationCode extends Notification
{
    use Queueable;

    public function __construct(public readonly int $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $formattedCode = str_pad((string) $this->code, 6, '0', STR_PAD_LEFT);

        return (new MailMessage)
            ->subject("{$formattedCode} is your verification code")
            ->greeting(__('Hello!'))
            ->line(__('Your verification code is:'))
            ->line("**{$formattedCode}**")
            ->line(__('This code expires in 10 minutes.'))
            ->line(__('If you did not request this code, no action is needed.'));
    }
}
```

## Step 3 — Register, log in, mark verified

The email is marked verified at the moment the account is created, because a correct code already proves the user controls the mailbox. There is no separate verification link for these users.

`app/Actions/Auth/RegisterUserAction.php`

```php
class RegisterUserAction
{
    public function __invoke(string $name, string $email): User
    {
        $user = DB::transaction(function () use ($name, $email) {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Str::random(64),   // never shown, never checked
                'email_verified_at' => now(),    // the code proved the mailbox
            ]);

            // App-specific setup goes here, in the same transaction.
            // We create the user's personal team.

            return $user;
        });

        event(new Registered($user));

        return $user;
    }
}
```

- `Registered` is fired after the transaction commits. Laravel's built-in `SendEmailVerificationNotification` listener checks `hasVerifiedEmail()` first, so no verification link goes out.
- Because `email_verified_at` is set, routes behind the `verified` middleware open straight away.
- Keep Fortify's `emailVerification` feature and its verify-email page anyway. They cover any user whose `email_verified_at` is null from some other path.

`app/Actions/Auth/LoginUserAction.php` — the single place anyone is logged in. `Auth::login()` regenerates the session id, so there is no session fixation.

```php
class LoginUserAction
{
    public function __construct(private readonly LogAuthActivityAction $logAuthActivity) {}

    public function __invoke(User $user, bool $remember = false): void
    {
        Auth::login($user, $remember);

        ($this->logAuthActivity)($user, 'auth.logged_in', 'User logged in');
    }
}
```

`LogAuthActivityAction` is optional. Ours writes a spatie activity-log entry with the IP, Cloudflare country and user agent, which a global middleware puts into Laravel `Context` on each request.

## Step 4 — The login wizard

One Livewire component, `App\Livewire\Auth\LoginWizard`, with a `$step` of 1 (email), 2 (code) or 3 (name, new users only). Every property that decides who gets logged in is `#[Locked]`, so the browser cannot change it.

```php
class LoginWizard extends Component
{
    #[Locked] public int $step = 1;
    #[Locked] public bool $isNewUser = false;
    #[Locked] public string $verifiedEmail = '';  // set only after a correct code

    public string $email = '';
    public string $code = '';
    public string $name = '';
    public bool $rememberMe = false;

    public function submitEmail(SendOtpAction $sendOtp): void
    {
        $this->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $this->email = Str::lower($this->email);

        try {
            ($sendOtp)('auth', $this->email);
        } catch (ThrottleRequestsException) {
            $this->addError('email', __('Too many codes requested. Please try again in an hour.'));
            return;
        }

        $this->isNewUser = ! User::where('email', $this->email)->exists();
        $this->step = 2;
    }

    public function verifyCode(VerifyOtpAction $verifyOtp, LoginUserAction $loginUser): void
    {
        $result = ($verifyOtp)('auth', $this->email, $this->code);

        match ($result) {
            OtpResult::RateLimited => $this->addError('code', __('Too many attempts. Please wait 5 minutes and request a new code.')),
            OtpResult::Expired => [$this->addError('code', __('Your verification code has expired. Please request a new one.')), $this->step = 1],
            OtpResult::Invalid => $this->addError('code', __('The verification code is incorrect.')),
            OtpResult::Verified => null,
        };

        if ($result !== OtpResult::Verified) {
            return;
        }

        if ($this->isNewUser) {
            $this->verifiedEmail = $this->email;
            $this->step = 3;
            return;
        }

        $user = User::where('email', $this->email)->firstOrFail();
        ($loginUser)($user, $this->rememberMe);
        $this->redirectAfterLogin($user);
    }

    public function resendCode(): void
    {
        if ($this->step !== 2) {
            return;
        }
        $this->code = '';
        $this->resetErrorBag();
        $this->submitEmail(resolve(SendOtpAction::class));
    }

    public function backToEmail(): void
    {
        $this->step = 1;
        $this->code = '';
        $this->resetErrorBag();
    }

    public function createAccount(RegisterUserAction $registerUser, LoginUserAction $loginUser): void
    {
        if (empty($this->verifiedEmail)) {
            $this->step = 1;
            return;
        }

        $validated = $this->validate(['name' => ['required', 'string', 'max:255']]);

        $user = ($registerUser)(name: $validated['name'], email: $this->verifiedEmail);
        ($loginUser)($user, $this->rememberMe);
        $this->redirectAfterLogin($user);
    }

    private function redirectAfterLogin(User $user): void
    {
        if ($intendedUrl = session()->pull('url.intended')) {
            $this->redirect($intendedUrl);  // full load: may be another subdomain
            return;
        }
        $this->redirect(route('dashboard'), navigate: true);
    }
}
```

Our version writes the three error branches as separate `if` blocks; the `match` above is a condensed equivalent. Ours also collects an optional organization name on step 3 and builds a team-scoped dashboard URL.

The things that matter in this component:

1. `createAccount` registers `$verifiedEmail`, never `$email`. `$email` is a public, editable property; `$verifiedEmail` is locked and only set after `VerifyOtpAction` returns `Verified`.
2. The empty-`$verifiedEmail` guard means calling `createAccount` directly, skipping the code step, does nothing.
3. An expired code sends the user back to step 1 to request a new one.
4. `redirectAfterLogin` honours `url.intended`, so the `auth` middleware's "log in first" redirect returns the user where they were going.

### The view

`resources/views/livewire/auth/login-wizard.blade.php` is one `@if` per step.

- **Step 1:** `<form wire:submit="submitEmail">` with a `flux:input` of type email (`autocomplete="email"`), a "Remember me" `flux:checkbox` bound to `rememberMe`, and a Continue button.
- **Step 2:** heading "Welcome back" or "Create your account" depending on `$isNewUser`, and "We sent a 6-digit code to :email". The code field is `<flux:otp wire:model="code" length="6" submit="auto" />`, which submits by itself on the sixth digit. Below it, a Resend link (`wire:click="resendCode"`) and a "Use a different email" link (`wire:click="backToEmail"`).
- **Step 3:** a "Full name" `flux:input` (`autocomplete="name"`), a "Create account" button, and the Terms of Service and Privacy Policy links under it.

### Wiring `/login`

Fortify still registers `GET /login`, `POST /logout` and the email verification routes. Point its login view at a page that renders the wizard, and switch off password checks so Fortify's `POST /login` can never authenticate anyone:

```php
// FortifyServiceProvider::boot()
Fortify::loginView(fn () => view('pages::auth.login'));
Fortify::verifyEmailView(fn () => view('pages::auth.verify-email'));
Fortify::authenticateUsing(fn (Request $request) => null);
Fortify::confirmPasswordsUsing(fn ($user, ?string $password = null) => false);
```

```blade
{{-- resources/views/pages/auth/login.blade.php --}}
<x-layouts::auth :title="__('Log in')">
    <livewire:auth.login-wizard />
</x-layouts::auth>
```

There is no separate `/register` page. A "Sign up" button anywhere on the site links to `/login`.

## Security

A guesser gets at most 10 tries at any one code (5 per 5 minutes, over its 10-minute life) against 900,000 possible values. Sends are capped at 3 per email per hour.

| Control | Where | Why |
| --- | --- | --- |
| `random_int(100000, 999999)` | `SendOtpAction` | Cryptographically secure; never `rand()` |
| 10-minute expiry | cache TTL | Short window for a leaked code |
| Single use | `Cache::forget` on success | A code can't be replayed |
| New send replaces old code | `Cache::put` | Only the newest email works |
| Verify throttle counted first | `VerifyOtpAction` | Wrong guesses can't skip the counter |
| Lowercased email | `submitEmail` | One cache key and one account per mailbox |
| `#[Locked]` step, `isNewUser`, `verifiedEmail` | `LoginWizard` | The browser can't jump to step 3 or swap the email |
| No password path | `FortifyServiceProvider` | Fortify's `POST /login` and password confirm always fail |

Known trade-offs we accepted:

- **Account existence is visible.** Step 2 says "Welcome back" or "Create your account". Make both headings the same if that matters to you.
- **Throttles are keyed on email only, not IP.** Anyone who knows an address can use up its 3 sends for an hour. Adding an IP-keyed limiter in front of `submitEmail` closes this.
- **Codes are stored in plain text in the cache.** Storing `hash('sha256', $code)` and comparing with `hash_equals` is a cheap hardening if your cache is shared or inspectable.
- **Rare race on sign-up.** Two tabs finishing step 3 for the same new email at once hit the `users.email` unique index; the second gets a server error.

## Tests to write

Pest feature tests. Use `Notification::fake()` and read the code back with `Cache::get('auth.code:'.$email)`; call `RateLimiter::clear(...)` in `beforeEach` so throttle counters don't leak between tests.

**Actions**

- [ ] `SendOtpAction` caches a 6-digit int under `auth.code:{email}`
- [ ] `SendOtpAction` sends `EmailVerificationCode` on demand to that email
- [ ] `SendOtpAction` throws `ThrottleRequestsException` on the 4th send in an hour
- [ ] `VerifyOtpAction` returns `Verified` for the right code and removes it from the cache
- [ ] `VerifyOtpAction` returns `Invalid` for a wrong code, `Expired` when nothing is cached
- [ ] `VerifyOtpAction` returns `RateLimited` on the 6th attempt, even with the right code
- [ ] `RegisterUserAction` sets `email_verified_at` and fires `Registered`

**Wizard** (`Livewire::test(LoginWizard::class)`)

- [ ] New email: email → code → name creates the user, logs them in, redirects to the dashboard
- [ ] The new user has `email_verified_at` set and no verification email was sent
- [ ] Existing email: email → code logs in without step 3 and creates no new user
- [ ] Mixed-case email logs into the lowercase account
- [ ] Wrong code shows the error and stays on step 2; expired code returns to step 1
- [ ] `createAccount` called without a verified code creates nobody
- [ ] Setting `step` or `verifiedEmail` from the client is rejected (locked property)
- [ ] Redirects to `url.intended` when set

**Wiring**

- [ ] `GET /login` renders the wizard
- [ ] `POST /login` with a valid password does not authenticate
- [ ] `/register` and `/forgot-password` return 404
