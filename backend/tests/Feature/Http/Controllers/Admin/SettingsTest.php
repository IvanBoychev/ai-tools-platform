<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Enums\Role;
use App\Enums\TwoFactorPolicy;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\CacheKeys;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

/**
 * `GET/PUT /api/admin/settings`: the 2FA policy (Day 4, D3 and D8).
 */
class SettingsTest extends TestCase
{
    use InteractsWithTwoFactor;
    use LazilyRefreshDatabase;

    private function owner(): User
    {
        return User::factory()->withRole(Role::Owner)->create();
    }

    public function test_the_default_policy_is_owner(): void
    {
        $this->actingAs($this->owner())->getJson('/api/admin/settings')
            ->assertOk()
            ->assertExactJson(['two_factor_policy' => ['value' => 'owner', 'label' => 'Само собственикът']]);
    }

    public function test_the_owner_changes_the_policy_and_it_is_audited(): void
    {
        $owner = $this->owner();

        $this->asSpa()->actingAs($owner)->withConfirmedPassword()
            ->putJson('/api/admin/settings', ['two_factor_policy' => 'all'])
            ->assertOk()
            ->assertExactJson(['two_factor_policy' => ['value' => 'all', 'label' => 'Всички потребители']]);

        $this->assertDatabaseHas('settings', ['key' => 'two_factor_policy', 'value' => 'all']);
        $log = AuditLog::query()->where('action', 'settings.updated')->sole();
        $this->assertSame($owner->id, $log->user_id);
        // Not assertSame: a MySQL JSON column returns the keys in its own order (key, new, old).
        $this->assertEquals(['key' => 'two_factor_policy', 'old' => 'owner', 'new' => 'all'], $log->metadata);
        $this->getJson('/api/admin/settings')->assertJsonPath('two_factor_policy.value', 'all');
    }

    public function test_the_change_takes_effect_for_users_at_once(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->create();
        $this->actingAs($qa)->getJson('/api/tools')->assertOk(); // warms the cached policy

        $this->asSpa()->actingAs($this->owner())->withConfirmedPassword()
            ->putJson('/api/admin/settings', ['two_factor_policy' => 'all'])->assertOk();

        $this->actingAs($qa)->getJson('/api/tools')->assertForbidden()->assertJsonPath('code', 'two_factor_required');
    }

    public function test_the_change_needs_a_recent_password_confirmation(): void
    {
        $this->asSpa()->actingAs($this->owner())
            ->putJson('/api/admin/settings', ['two_factor_policy' => 'all'])
            ->assertStatus(423);

        $this->assertDatabaseCount('settings', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_saving_the_same_value_changes_nothing_and_writes_no_audit_row(): void
    {
        $this->setTwoFactorPolicy(TwoFactorPolicy::All);
        $before = DB::table('settings')->first();

        $this->asSpa()->actingAs($this->owner())->withConfirmedPassword()
            ->putJson('/api/admin/settings', ['two_factor_policy' => 'all'])
            ->assertOk();

        $this->assertEquals($before, DB::table('settings')->first());
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_saving_the_default_creates_no_row(): void
    {
        $this->asSpa()->actingAs($this->owner())->withConfirmedPassword()
            ->putJson('/api/admin/settings', ['two_factor_policy' => 'owner'])
            ->assertOk();

        $this->assertDatabaseCount('settings', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidPolicies(): array
    {
        return ['missing' => [null], 'unknown value' => ['nobody'], 'a list' => [['all']], 'empty' => ['']];
    }

    #[DataProvider('invalidPolicies')]
    public function test_an_invalid_policy_is_422_with_a_bulgarian_message(mixed $value): void
    {
        $this->asSpa()->actingAs($this->owner())->withConfirmedPassword()
            ->putJson('/api/admin/settings', ['two_factor_policy' => $value])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('two_factor_policy');

        $this->assertDatabaseCount('settings', 0);
    }

    public function test_the_required_message_names_the_field_in_bulgarian(): void
    {
        $this->asSpa()->actingAs($this->owner())->withConfirmedPassword()
            ->putJson('/api/admin/settings', [])
            ->assertJsonValidationErrors(['two_factor_policy' => 'Полето „Политика за двуфакторна защита“ е задължително.']);
    }

    public function test_the_policy_is_read_from_the_cache_on_the_second_request(): void
    {
        $qa = User::factory()->withRole(Role::Qa)->create();
        $this->setTwoFactorPolicy(TwoFactorPolicy::All);
        $qa->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($qa)->getJson('/api/tools')->assertOk(); // warms the cache

        $queries = 0;
        DB::listen(function ($query) use (&$queries): void {
            if (str_contains($query->sql, 'settings')) {
                $queries++;
            }
        });
        $this->getJson('/api/tools')->assertOk();
        $this->getJson('/api/roles')->assertOk();

        $this->assertSame(0, $queries);
        $this->assertSame('all', Cache::get(CacheKeys::SETTING_TWO_FACTOR_POLICY));
    }

    public function test_the_cached_policy_is_forgotten_after_a_change(): void
    {
        Cache::put(CacheKeys::SETTING_TWO_FACTOR_POLICY, 'owner');

        $this->asSpa()->actingAs($this->owner())->withConfirmedPassword()
            ->putJson('/api/admin/settings', ['two_factor_policy' => 'all'])->assertOk();

        // Forgotten, then read again by the response: never the old value.
        $this->assertNotSame('owner', Cache::get(CacheKeys::SETTING_TWO_FACTOR_POLICY));
    }

    public function test_a_rejected_request_leaves_the_cache_alone(): void
    {
        Cache::put(CacheKeys::SETTING_TWO_FACTOR_POLICY, 'owner');

        $this->asSpa()->actingAs($this->owner())
            ->putJson('/api/admin/settings', ['two_factor_policy' => 'all'])->assertStatus(423);
        $this->asSpa()->actingAs(User::factory()->withRole(Role::Qa)->create())->withConfirmedPassword()
            ->putJson('/api/admin/settings', ['two_factor_policy' => 'all'])->assertForbidden();

        $this->assertSame('owner', Cache::get(CacheKeys::SETTING_TWO_FACTOR_POLICY));
    }

    public function test_the_audit_row_has_no_value_besides_the_policy_names(): void
    {
        $this->asSpa()->actingAs($this->owner())->withConfirmedPassword()
            ->putJson('/api/admin/settings', ['two_factor_policy' => 'all'])->assertOk();

        $log = AuditLog::query()->where('action', 'settings.updated')->sole();
        $this->assertEqualsCanonicalizing(['key', 'old', 'new'], array_keys($log->metadata));
        $this->assertNull($log->subject_type);
    }
}
