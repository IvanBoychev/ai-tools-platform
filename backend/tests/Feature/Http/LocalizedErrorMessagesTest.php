<?php

namespace Tests\Feature\Http;

use App\Enums\Role;
use App\Enums\ToolStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\InteractsWithToolApi;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

/**
 * Day 5 Stage 2b, item 3: the framework's English bodies (403 policy, 404 binding, 401, 419, 423)
 * answer in Bulgarian. The frontend reacts to the status and `code`, never to this text; the text
 * is for DevTools, other clients and screens that show `message` later.
 */
class LocalizedErrorMessagesTest extends TestCase
{
    use InteractsWithToolApi;
    use InteractsWithTwoFactor;
    use LazilyRefreshDatabase;

    private const FORBIDDEN = 'Нямаш права за това действие.';

    private const NOT_FOUND = 'Не е намерено.';

    private const UNAUTHENTICATED = 'Не си влязъл в профила си.';

    private const SESSION_EXPIRED = 'Сесията изтече. Презареди страницата.';

    private const PASSWORD_REQUIRED = 'Потвърди паролата си, за да продължиш.';

    // --- 403: a policy that says no without a message of its own ----------------------------------------------------

    public function test_updating_and_deleting_someone_elses_tool_is_403_in_bulgarian(): void
    {
        $tool = $this->toolWithStatus(ToolStatus::Approved);
        $stranger = User::factory()->withRole(Role::Qa)->create();

        $this->putTool($stranger, $tool, $this->validToolPayload())
            ->assertForbidden()->assertExactJson(['message' => self::FORBIDDEN]);
        $this->actingAs($stranger)->deleteJson("/api/tools/{$tool->id}")
            ->assertForbidden()->assertExactJson(['message' => self::FORBIDDEN]);
    }

    public function test_the_user_list_is_403_in_bulgarian_for_a_non_owner(): void
    {
        $this->actingAs(User::factory()->withRole(Role::Pm)->create())
            ->getJson('/api/users')
            ->assertForbidden()->assertExactJson(['message' => self::FORBIDDEN]);
    }

    public function test_a_policy_message_of_its_own_is_kept(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();

        $this->asSpa()->actingAs($owner)->postJson("/api/admin/users/{$owner->id}/two-factor/reset")
            ->assertForbidden()
            ->assertJson(['message' => 'Не можете да нулирате собствената си двуфакторна защита.']);
    }

    public function test_the_role_middleware_message_is_unchanged(): void
    {
        $this->actingAs(User::factory()->withRole(Role::Qa)->create())
            ->getJson('/api/admin/stats')
            ->assertForbidden()->assertJson(['message' => 'Нямате достъп до тази част от приложението.']);
    }

    // --- 404: a bound model that does not exist (or is hidden) -------------------------------------------------------

    public function test_a_missing_and_a_hidden_tool_give_the_same_404_byte_for_byte(): void
    {
        $viewer = User::factory()->withRole(Role::Qa)->create();
        $hidden = $this->toolWithStatus(ToolStatus::Pending);
        $missingId = $hidden->id + 1000;

        $hiddenBody = $this->actingAs($viewer)->getJson("/api/tools/{$hidden->id}")->assertNotFound()->getContent();
        $missingBody = $this->actingAs($viewer)->getJson("/api/tools/{$missingId}")->assertNotFound()->getContent();

        $this->assertSame($missingBody, $hiddenBody);
        $this->assertSame(json_encode(['message' => self::NOT_FOUND], JSON_UNESCAPED_UNICODE), json_encode(json_decode($missingBody), JSON_UNESCAPED_UNICODE));
    }

    public function test_the_404_does_not_name_the_model_class_or_the_id(): void
    {
        $viewer = User::factory()->withRole(Role::Qa)->create();

        foreach (['put', 'delete', 'get'] as $method) {
            $body = $this->actingAs($viewer)->json($method, '/api/tools/987654')->assertNotFound()->getContent();

            $this->assertStringNotContainsString('App\\\\Models', $body);
            $this->assertStringNotContainsString('987654', $body);
        }
    }

    public function test_a_missing_user_in_the_admin_api_is_the_same_bulgarian_404(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();

        $this->asSpa()->actingAs($owner)->postJson('/api/admin/users/987654/two-factor/reset')
            ->assertNotFound()->assertExactJson(['message' => self::NOT_FOUND]);
    }

    // --- 401 and 419 -------------------------------------------------------------------------------------------------

    public function test_a_guest_is_401_in_bulgarian(): void
    {
        $this->getJson('/api/tools')->assertUnauthorized()->assertExactJson(['message' => self::UNAUTHENTICATED]);
        $this->getJson('/api/user')->assertUnauthorized()->assertExactJson(['message' => self::UNAUTHENTICATED]);
    }

    public function test_a_missing_csrf_token_is_419_in_bulgarian(): void
    {
        // The CSRF middleware is switched off while the environment is `testing`.
        $this->app['env'] = 'local';

        $this->postJson('/login', ['email' => 'a@b.test', 'password' => 'x'])
            ->assertStatus(419)->assertExactJson(['message' => self::SESSION_EXPIRED]);
    }

    // --- 423 ---------------------------------------------------------------------------------------------------------

    public function test_the_password_confirmation_is_423_in_bulgarian_on_every_password_confirm_route(): void
    {
        $owner = User::factory()->withRole(Role::Owner)->create();
        $target = User::factory()->withRole(Role::Qa)->withTwoFactor()->create();

        $this->asSpa()->actingAs($owner);
        $this->putJson('/api/admin/settings', ['two_factor_policy' => 'all'])
            ->assertStatus(423)->assertExactJson(['message' => self::PASSWORD_REQUIRED]);
        $this->postJson("/api/admin/users/{$target->id}/two-factor/reset")
            ->assertStatus(423)->assertExactJson(['message' => self::PASSWORD_REQUIRED]);
        $this->postJson('/user/two-factor-authentication')
            ->assertStatus(423)->assertExactJson(['message' => self::PASSWORD_REQUIRED]);
    }
}
