# Laravel + Livewire OTP Starter Kit

A fork of the official [Laravel Livewire starter kit](https://github.com/laravel/livewire-starter-kit) (teams edition) with **no passwords**. Users sign up and log in with a 6-digit code sent to their email, or with a passkey.

Everything else from the official kit stays: teams and invitations, the `/{team}/dashboard` layout, profile and appearance settings, Livewire 4, Flux UI and Tailwind.

## Install

From Packagist:

```bash
laravel new my-app --using=mikhailkozlov/livewire-otp-starter-kit
```

Or straight from GitHub (no Packagist needed):

```bash
laravel new my-app --using=https://github.com/mikhailkozlov/livewire-otp-starter-kit
```

During install you choose which optional features to keep: email verification, passkeys, and "confirm identity before sensitive settings".

## How sign-in works

One screen at `/login` handles both sign-up and login:

1. The user enters their email, and we send them a 6-digit code.
2. A correct code logs in an existing user.
3. A new email is asked for a name. The account is created already verified, with a personal team.

A passkey button sits next to the email form, and a passkey signs the user in on its own.

Sensitive pages (Settings → Security, adding a passkey) still use Laravel's `password.confirm` middleware, but the confirm page asks for a passkey or an emailed code instead of a password. Deleting an account also needs an emailed code. A new email on the Profile page is saved only after the code sent to that address is entered, so nobody can claim an address they don't own.

There is no `/register`, password reset or authenticator-app 2FA. A "Sign up" link anywhere should point to `route('login')`.

## Limits

| What | Limit |
| --- | --- |
| Code lifetime | 10 minutes, single use, and a new code replaces the old one |
| Codes sent per email | 3 per hour |
| Codes sent per IP | 10 per hour (see proxies below) |
| Wrong guesses per email | 5 per 5 minutes |

Codes are stored as SHA-256 hashes in the cache, and keys are namespaced per purpose (`auth`, `confirm`, `delete-account`, `change-email`), so a code for one action can't be used for another.

## Requirements

- **A shared cache store.** Codes and throttle counters live in the cache. Use `database` (the default) or Redis. The `array` store, or a `file` store on several servers, breaks sign-in when the send and the check hit different servers.
- **Real client IPs behind a proxy.** The per-IP limit uses `request()->ip()`. Behind a load balancer or Cloudflare, configure `$middleware->trustProxies(at: ...)` in `bootstrap/app.php`. Otherwise every visitor shares the proxy's IP, and after 10 codes in an hour nobody can sign in.
- **A working mailer.** Locally, the `log` mailer writes codes to `storage/logs/laravel.log`. Herd or Mailpit also work.

## Getting updates from the official kit

This repo keeps the official kit's history. To pull in upstream changes:

```bash
git remote add upstream https://github.com/laravel/livewire-starter-kit
```

```bash
git fetch upstream
```

```bash
git merge upstream/teams
```

Expect conflicts only in the auth files this kit changes. Apps already created from the kit are copies and don't receive updates.

## Documentation

- [docs/email-code-auth-spec.md](docs/email-code-auth-spec.md): how the email-code flow works and why.
- [Laravel starter kit docs](https://laravel.com/docs/starter-kits): everything not related to auth.

## License

MIT, like the official starter kit it's based on.
