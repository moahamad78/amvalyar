<?php

declare(strict_types=1);

namespace Tests\Feature\Permissions;

use App\Models\User;
use App\Services\NavigationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Every demo role must keep every cartable its route permissions allow, even
 * while its queue is empty. A menu entry that silently disappears is a hidden
 * workspace; an entry with no route access is a dead link.
 */
final class WorkspaceMenuMatrixTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * The cartables whose visibility is decided by an open queue, a role or a
     * permission instead of an unconditional menu entry.
     */
    private const CARTABLES = [
        'approvals.index',
        'specialist-approvals.index',
        'warehouse-recoveries.index',
        'final-warehouse-deliveries.index',
        'asset-manager-requests.index',
    ];

    /**
     * @return array<string, list<string>>
     */
    private function expected(): array
    {
        return [
            'company_admin' => ['approvals.index', 'asset-manager-requests.index'],
            'chief_asset_keeper' => ['approvals.index', 'asset-manager-requests.index'],
            'finance_manager' => ['approvals.index'],
            'accounting_head' => ['approvals.index'],
            'inspection_head' => ['approvals.index'],
            'ceo' => ['approvals.index'],
            'engineering_head' => ['approvals.index', 'specialist-approvals.index'],
            'hr_manager' => ['approvals.index'],
            'systems_manager' => ['approvals.index', 'specialist-approvals.index'],
            'production_planning_head' => ['approvals.index'],
            'production_head' => ['approvals.index'],
            'qc_rnd_head' => ['approvals.index', 'specialist-approvals.index'],
            'administrative_head' => ['approvals.index', 'specialist-approvals.index'],
            'factory_manager' => ['approvals.index', 'specialist-approvals.index'],
            'commercial_manager' => ['approvals.index'],
            'warehouse_supervisor' => [
                'approvals.index',
                'final-warehouse-deliveries.index',
                'warehouse-recoveries.index',
            ],
            'unit_manager' => ['approvals.index'],
            'employee' => ['approvals.index'],
        ];
    }

    public function test_every_demo_role_sees_exactly_the_cartables_its_route_permissions_allow(): void
    {
        $navigation = app(NavigationService::class);

        foreach ($this->expected() as $roleName => $expected) {
            $user = User::withoutGlobalScopes()
                ->where('username', 'kimia.'.str_replace('_', '.', $roleName))
                ->firstOrFail();

            $visible = collect($navigation->forUser($user))
                ->flatMap(fn (array $group): array => array_column($group['items'] ?? [], 'route'))
                ->intersect(self::CARTABLES)
                ->values()
                ->all();

            sort($visible);
            sort($expected);

            self::assertSame($expected, $visible, $roleName.': cartable menu mismatch.');

            $this->loginAs($user);

            $dashboard = $this->get(route('dashboard'))->assertOk();

            foreach ($expected as $routeName) {
                $dashboard->assertSee(route($routeName), false);
                $this->get(route($routeName))->assertOk();
            }
        }
    }

    private function loginAs(User $user): void
    {
        $sessionId = (string) Str::uuid();

        DB::table('login_sessions')->insert([
            'session_id' => $sessionId,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Workspace menu matrix test',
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
