<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
/* @chisel-passkeys */
use Illuminate\Support\Facades\Route;
/* @end-chisel-passkeys */
use Tests\TestCase;

class RemovedRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_registration_reset_and_two_factor_routes_do_not_exist(): void
    {
        $this->get('/register')->assertNotFound();
        $this->get('/forgot-password')->assertNotFound();
        $this->get('/reset-password/some-token')->assertNotFound();
        $this->get('/two-factor-challenge')->assertNotFound();
    }

    /* @chisel-passkeys */
    public function test_passkey_routes_still_exist(): void
    {
        $this->assertTrue(Route::has('passkey.login-options'));
        $this->assertTrue(Route::has('passkey.confirm-options'));
    }
    /* @end-chisel-passkeys */
}
