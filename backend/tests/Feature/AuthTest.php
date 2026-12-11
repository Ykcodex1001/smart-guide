<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_register_and_get_a_token(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'full_name' => 'Amina B.',
            'phone' => '0555123456',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'role' => 'customer',
        ])->assertCreated()
            ->assertJsonPath('user.role', 'customer')
            ->assertJsonStructure(['token', 'token_type', 'user' => ['id', 'full_name', 'phone']]);

        $this->assertDatabaseHas('users', ['phone' => '0555123456', 'role' => 'customer']);
    }

    public function test_admin_role_cannot_be_self_assigned(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'full_name' => 'X', 'phone' => '0555000000',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
            'role' => 'admin',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    public function test_login_with_phone_or_email(): void
    {
        $user = User::factory()->create(['phone' => '0661000000', 'email' => 'a@example.com']);

        $this->postJson('/api/v1/auth/login', ['login' => '0661000000', 'password' => 'password'])
            ->assertOk()->assertJsonPath('user.id', $user->id);

        $this->postJson('/api/v1/auth/login', ['login' => 'a@example.com', 'password' => 'password'])
            ->assertOk();

        $this->postJson('/api/v1/auth/login', ['login' => 'a@example.com', 'password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('login');
    }

    public function test_error_messages_follow_accept_language(): void
    {
        User::factory()->create(['phone' => '0661000000']);

        $this->postJson('/api/v1/auth/login', ['login' => '0661000000', 'password' => 'wrong'], ['Accept-Language' => 'fr'])
            ->assertJsonPath('errors.login.0', 'Ces identifiants ne correspondent pas à nos enregistrements.');
    }

    public function test_me_and_logout(): void
    {
        $token = $this->postJson('/api/v1/auth/register', [
            'full_name' => 'M', 'phone' => '0770000000',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
            'role' => 'merchant',
        ])->json('token');

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('data.role', 'merchant')->assertJsonPath('data.has_store', false);

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
