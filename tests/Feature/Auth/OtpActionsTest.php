<?php

namespace Tests\Feature\Auth;

use App\Actions\Auth\SendOtpAction;
use App\Actions\Auth\VerifyOtpAction;
use App\Enums\OtpResult;
use App\Notifications\EmailVerificationCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OtpActionsTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'person@example.test';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_it_stores_a_sha256_hash_of_a_six_digit_code(): void
    {
        $code = $this->sendCode();

        $this->assertGreaterThanOrEqual(100000, $code);
        $this->assertLessThanOrEqual(999999, $code);
        $this->assertSame(hash('sha256', (string) $code), Cache::get('auth.code:'.self::EMAIL));
    }

    public function test_it_sends_the_code_on_demand_to_the_email(): void
    {
        $this->sendCode();

        Notification::assertSentOnDemand(
            EmailVerificationCode::class,
            fn (EmailVerificationCode $notification, array $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === self::EMAIL,
        );
    }

    public function test_mail_subject_starts_with_the_code(): void
    {
        $code = $this->sendCode();

        $mail = (new EmailVerificationCode($code))->toMail(new AnonymousNotifiable);

        $this->assertSame("{$code} is your verification code", $mail->subject);
    }

    public function test_a_new_send_replaces_the_previous_code(): void
    {
        $firstCode = $this->sendCode();
        $secondCode = $this->sendCode();

        $this->assertSame(OtpResult::Invalid, $this->verify((string) $firstCode === (string) $secondCode ? '000000' : (string) $firstCode));
        $this->assertSame(OtpResult::Verified, $this->verify((string) $secondCode));
    }

    public function test_it_throws_on_the_fourth_send_for_one_email_within_an_hour(): void
    {
        $sendOtp = app(SendOtpAction::class);

        foreach (range(1, 3) as $attempt) {
            $sendOtp('auth', self::EMAIL, '10.0.0.'.$attempt);
        }

        $this->expectException(ThrottleRequestsException::class);

        $sendOtp('auth', self::EMAIL, '10.0.0.9');
    }

    public function test_it_throws_on_the_eleventh_send_from_one_ip_across_different_emails(): void
    {
        $sendOtp = app(SendOtpAction::class);

        foreach (range(1, 10) as $attempt) {
            $sendOtp('auth', "person{$attempt}@example.test", '10.0.0.1');
        }

        $this->expectException(ThrottleRequestsException::class);

        $sendOtp('auth', 'person11@example.test', '10.0.0.1');
    }

    public function test_it_verifies_the_right_code_only_once(): void
    {
        $code = $this->sendCode();

        $this->assertSame(OtpResult::Verified, $this->verify((string) $code));
        $this->assertSame(OtpResult::Expired, $this->verify((string) $code));
    }

    public function test_it_returns_invalid_for_a_wrong_code(): void
    {
        $code = $this->sendCode();

        $wrongCode = $code === 999999 ? '100000' : (string) ($code + 1);

        $this->assertSame(OtpResult::Invalid, $this->verify($wrongCode));
    }

    public function test_it_returns_expired_when_no_code_is_cached(): void
    {
        $this->assertSame(OtpResult::Expired, $this->verify('123456'));
    }

    public function test_it_trims_whitespace_around_the_entered_code(): void
    {
        $code = $this->sendCode();

        $this->assertSame(OtpResult::Verified, $this->verify(" {$code} "));
    }

    public function test_it_returns_rate_limited_on_the_sixth_attempt_even_with_the_right_code(): void
    {
        $code = $this->sendCode();

        foreach (range(1, 5) as $attempt) {
            $this->verify('000000');
        }

        $this->assertSame(OtpResult::RateLimited, $this->verify((string) $code));
    }

    public function test_codes_do_not_cross_purposes(): void
    {
        $code = $this->sendCode('delete-account');

        $this->assertSame(OtpResult::Expired, $this->verify((string) $code));
    }

    private function sendCode(string $purpose = 'auth'): int
    {
        app(SendOtpAction::class)($purpose, self::EMAIL, '127.0.0.1');

        $code = null;

        Notification::assertSentOnDemand(EmailVerificationCode::class, function (EmailVerificationCode $notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        return $code;
    }

    private function verify(string $code, string $purpose = 'auth'): OtpResult
    {
        return app(VerifyOtpAction::class)($purpose, self::EMAIL, $code);
    }
}
