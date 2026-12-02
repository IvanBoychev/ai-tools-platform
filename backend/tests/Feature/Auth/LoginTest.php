<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_valid_credentials_log_the_user_in_and_return_200(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_returns_422_and_does_not_log_in(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('email');
        $this->assertGuest();
    }

    public function test_unknown_email_returns_the_same_422_as_a_wrong_password(): void
    {
        $user = User::factory()->create();
        $wrongPassword = $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $unknownEmail = $this->postJson('/login', [
            'email' => 'nobody@example.test',
            'password' => 'wrong-password',
        ]);

        $unknownEmail->assertUnprocessable();
        $this->assertSame($wrongPassword->json(), $unknownEmail->json());
        $this->assertGuest();
    }

    public function test_sixth_failed_attempt_within_a_minute_returns_429(): void
    {
        $this->freezeTime();
        $credentials = [
            'email' => User::factory()->create()->email,
            'password' => 'wrong-password',
        ];
        foreach (range(1, 5) as $attempt) {
            $this->postJson('/login', $credentials)->assertUnprocessable();
        }

        $response = $this->postJson('/login', $credentials);

        $response->assertTooManyRequests();
        $response->assertHeader('Retry-After');
        $this->assertGuest();
    }
}
