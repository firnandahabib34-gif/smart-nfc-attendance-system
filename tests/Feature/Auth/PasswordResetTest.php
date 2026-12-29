<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_forgot_password_routes_are_disabled(): void
    {
        $this->get('/forgot-password')->assertStatus(404);
        $this->post('/forgot-password', ['email' => 'admin@smartnfc.com'])->assertStatus(404);
    }
}
