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
 * The sidebar is the tenant's map of the system: every link it shows must open
 * for that role, and no cartable the role's routes allow may be hidden. The
 * matrix runs against every demo role, not only the queue-driven workspaces.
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
            'warehouse_manager' => [
                'approvals.index',
                'final-warehouse-deliveries.index',
                'warehouse-recoveries.index',
            ],
            'asset_manager' => ['approvals.index', 'asset-manager-requests.index'],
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
            $visible = $this->menuRoutes($navigation->forUser($this->user($roleName)))
                ->intersect(self::CARTABLES)
                ->values()
                ->all();

            sort($visible);
            sort($expected);

            self::assertSame($expected, $visible, $roleName.': cartable menu mismatch.');
        }
    }

    public function test_every_menu_link_of_every_demo_role_really_opens(): void
    {
        $navigation = app(NavigationService::class);

        $broken = [];

        foreach (array_keys($this->expected()) as $roleName) {
            $user = $this->user($roleName);

            $routes = $this->menuRoutes($navigation->forUser($user));

            $this->loginAs($user);

            $dashboard = $this->get(route('dashboard'))->assertOk();

            foreach ($routes as $routeName) {
                if (! str_contains((string) $dashboard->getContent(), route($routeName))) {
                    $broken[] = $roleName.' menu link missing from the sidebar: '.$routeName;
                }

                $status = $this->get(route($routeName))->status();

                if ($status !== 200) {
                    $broken[] = $roleName.' cannot open its own menu link '.$routeName.' ('.$status.')';
                }
            }
        }

        self::assertSame([], $broken, "Menu links that do not open:\n".implode("\n", $broken));
    }

    /**
     * @param  array<int, array<string, mixed>>  $groups
     * @return \Illuminate\Support\Collection<int, string>
     */
    private function menuRoutes(array $groups): \Illuminate\Support\Collection
    {
        return collect($groups)
            ->flatMap(fn (array $group): array => array_column($group['items'] ?? [], 'route'))
            ->filter()
            ->unique()
            ->values();
    }

    private function user(string $roleName): User
    {
        return User::withoutGlobalScopes()
            ->where('username', 'kimia.'.str_replace('_', '.', $roleName))
            ->firstOrFail();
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
