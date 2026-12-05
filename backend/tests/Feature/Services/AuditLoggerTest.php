<?php

namespace Tests\Feature\Services;

use App\Enums\AuditAction;
use App\Models\Tool;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class AuditLoggerTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * A request as the logger sees it, from the given user.
     */
    private function requestFrom(?User $user, string $ip = '203.0.113.7', string $userAgent = 'Probe/1.0'): Request
    {
        $request = Request::create('/api/tools', 'POST', server: ['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $userAgent]);
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    public function test_it_records_the_actor_subject_request_and_metadata(): void
    {
        $user = User::factory()->create();
        $tool = Tool::factory()->create(['name' => 'Logged Tool']);

        $row = (new AuditLogger($this->requestFrom($user)))->log(AuditAction::ToolCreated, $tool, ['status' => 'pending']);

        $row = $row->fresh();
        $this->assertSame($user->id, $row->user_id);
        $this->assertSame(AuditAction::ToolCreated, $row->action);
        $this->assertSame(Tool::class, $row->subject_type);
        $this->assertSame($tool->id, $row->subject_id);
        $this->assertSame('Logged Tool', $row->subject_label);
        $this->assertSame(['status' => 'pending'], $row->metadata);
        $this->assertSame('203.0.113.7', $row->ip);
        $this->assertSame('Probe/1.0', $row->user_agent);
    }

    public function test_an_explicit_actor_wins_over_the_request_user(): void
    {
        $requestUser = User::factory()->create();
        $actor = User::factory()->create();

        $row = (new AuditLogger($this->requestFrom($requestUser)))->log(AuditAction::ToolCreated, actor: $actor);

        $this->assertSame($actor->id, $row->user_id);
    }

    public function test_without_a_user_or_a_subject_the_row_has_null_fields_and_no_metadata(): void
    {
        $row = (new AuditLogger($this->requestFrom(null)))->log(AuditAction::ToolCreated);

        $row = $row->fresh();
        $this->assertNull($row->user_id);
        $this->assertNull($row->subject_type);
        $this->assertNull($row->subject_id);
        $this->assertNull($row->subject_label);
        $this->assertNull($row->metadata);
    }

    public function test_a_long_user_agent_is_cut_to_255_characters(): void
    {
        $row = (new AuditLogger($this->requestFrom(null, userAgent: str_repeat('a', 400))))->log(AuditAction::ToolCreated);

        $this->assertSame(255, mb_strlen($row->fresh()->user_agent));
    }
}
