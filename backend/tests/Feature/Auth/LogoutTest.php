<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_logout_ends_the_session_and_returns_204(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/logout');

        $response->assertNoContent();
        $this->assertGuest();
    }

    public function test_user_endpoint_returns_401_after_logout(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/logout');

        $response = $this->getJson('/api/user');

        $response->assertUnauthorized();
    }
}
