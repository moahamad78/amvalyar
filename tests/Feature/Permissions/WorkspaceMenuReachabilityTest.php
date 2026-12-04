<?php

declare(strict_types=1);

namespace Tests\Feature\Permissions;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A workspace whose queue is empty must stay reachable: hiding the only menu
 * link once the last task is handled strands the role.
 */
final class WorkspaceMenuReachabilityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_warehouse_recovery_stays_in_the_menu_for_a_warehouse_actor_without_rejected_branches(): void
    {
        $supervisor = $this->user('kimia.warehouse.supervisor');

        $this->loginAs($supervisor);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('warehouse-recoveries.index'), false)
            ->assertSee('اصلاح تخصیص انبار');
    }

    public function test_specialist_queue_stays_in_the_menu_for_a_configured_specialist_approver(): void
    {
        $engineeringHead = $this->user('kimia.engineering.head');

        $this->loginAs($engineeringHead);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('specialist-approvals.index'), false)
            ->assertSee('بررسی تخصصی');
    }

    public function test_a_role_outside_the_approval_routes_does_not_get_the_workspaces(): void
    {
        $employee = $this->user('kimia.employee');

        $this->loginAs($employee);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('specialist-approvals.index'), false)
            ->assertDontSee(route('warehouse-recoveries.index'), false);
    }

    private function user(string $username): User
    {
        return User::withoutGlobalScopes()
            ->where('username', $username)
            ->firstOrFail();
    }

    private function loginAs(User $user): void
    {
        $sessionId = (string) Str::uuid();

        DB::table('login_sessions')->insert([
            'session_id' => $sessionId,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Workspace menu reachability test',
            'computer_name' => 'test',
            'started_at' => now(),
            'last_activity_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)->withSession([
            'domain_session_id' => $sessionId,
            'domain_user_id' => $user->id,
        ]);
    }
}
