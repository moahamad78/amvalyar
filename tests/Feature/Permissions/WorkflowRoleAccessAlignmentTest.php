<?php

declare(strict_types=1);

namespace Tests\Feature\Permissions;

use App\Models\AssetMovementRequest;
use App\Models\DeliveryDispute;
use App\Models\InventoryRequest;
use App\Models\User;
use App\Services\AssetMovementAuthorizationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Guards the workflow-critical part of the Kimia role matrix:
 * the asset keeper can reach the completeness workspaces, the requester can
 * confirm receipt, and every role that may open a movement request owns at
 * least one movement operation.
 */
final class WorkflowRoleAccessAlignmentTest extends TestCase
{
    use DatabaseTransactions;

    private const MOVEMENT_ROLES = [
        'chief_asset_keeper',
        'factory_manager',
        'warehouse_supervisor',
        'unit_manager',
        'employee',
    ];

    public function test_asset_keeper_reaches_completeness_queue_and_asset_manager_cartable(): void
    {
        $keeper = $this->userFor('chief_asset_keeper');

        self::assertTrue(
            $keeper->hasPermission('asset_completeness.view'),
            'chief_asset_keeper must own the asset completeness permission.'
        );

        $this->loginAs($keeper);

        $this->get(route('asset-completeness.index'))->assertOk();
        $this->get(route('asset-manager-requests.index'))->assertOk();
    }

    public function test_requester_can_open_the_approval_cartable_to_confirm_receipt(): void
    {
        $requester = $this->userFor('employee');

        self::assertTrue($requester->hasPermission('approvals.view'));
        self::assertTrue($requester->hasPermission('approvals.act'));

        $this->loginAs($requester);

        $this->get(route('approvals.index'))->assertOk();
        $this->get(route('approvals.index'))
            ->assertSee('کارتابل');
    }

    public function test_every_role_that_may_create_movement_requests_has_a_movement_operation(): void
    {
        $authorization = app(AssetMovementAuthorizationService::class);

        foreach (self::MOVEMENT_ROLES as $roleName) {
            $user = $this->userFor($roleName);

            self::assertTrue(
                $user->hasPermission('asset_movement_requests.create'),
                $roleName.' must be able to submit a movement request.'
            );

            self::assertNotSame(
                [],
                $authorization->allowedMovementTypes($user),
                $roleName.' has no transfer/return/disposal permission, so the request form cannot start.'
            );
        }

        $employeeTypes = $authorization->allowedMovementTypes($this->userFor('employee'));
        self::assertContains(AssetMovementRequest::TYPE_TRANSFER, $employeeTypes);
        self::assertContains(AssetMovementRequest::TYPE_RETURN, $employeeTypes);

        $keeperTypes = $authorization->allowedMovementTypes($this->userFor('chief_asset_keeper'));
        self::assertContains(AssetMovementRequest::TYPE_TRANSFER, $keeperTypes);
        self::assertContains(AssetMovementRequest::TYPE_RETURN, $keeperTypes);
        self::assertContains(AssetMovementRequest::TYPE_DISPOSAL, $keeperTypes);

        self::assertSame(
            [
                AssetMovementRequest::TYPE_TRANSFER,
                AssetMovementRequest::TYPE_RETURN,
                AssetMovementRequest::TYPE_DISPOSAL,
            ],
            $authorization->allowedMovementTypes($this->userFor('company_admin')),
            'company_admin must keep every movement operation.'
        );
    }

    public function test_movement_request_form_opens_for_every_allowed_role(): void
    {
        foreach (self::MOVEMENT_ROLES as $roleName) {
            $user = $this->userFor($roleName);

            $this->loginAs($user);

            $this->get(route('asset-movement-requests.create'))
                ->assertOk();
        }
    }

    public function test_personnel_only_see_delivery_disputes_of_their_own_requests(): void
    {
        $employee = $this->userFor('employee');
        $unitManager = $this->userFor('unit_manager');

        $ownDispute = $this->disputeFor($employee, 'AUDIT-OWN-DISPUTE');
        $foreignDispute = $this->disputeFor($unitManager, 'AUDIT-FOREIGN-DISPUTE');

        $this->loginAs($employee);

        $this->get(route('delivery-disputes.index'))
            ->assertOk()
            ->assertSee($ownDispute->inventoryRequest->request_number)
            ->assertDontSee($foreignDispute->inventoryRequest->request_number);
    }

    public function test_inventory_requester_can_follow_their_own_request(): void
    {
        $requester = $this->userFor('commercial_manager');

        self::assertTrue(
            $requester->hasPermission('inventory_requests.view'),
            'A manager who filed an inventory request must be able to follow it.'
        );

        $ownRequest = InventoryRequest::withoutGlobalScopes()->create([
            'company_id' => $requester->company_id,
            'request_number' => 'AUDIT-OWN-REQUEST',
            'requester_user_id' => $requester->id,
            'status' => 'fulfilled',
        ]);

        $foreignRequest = InventoryRequest::withoutGlobalScopes()->create([
            'company_id' => $requester->company_id,
            'request_number' => 'AUDIT-FOREIGN-REQUEST',
            'requester_user_id' => $this->userFor('employee')->id,
            'status' => 'fulfilled',
        ]);

        $this->loginAs($requester);

        $this->get(route('inventory-requests.index'))
            ->assertOk()
            ->assertSee($ownRequest->request_number)
            ->assertDontSee($foreignRequest->request_number);
    }

    private function disputeFor(User $requester, string $requestNumber): DeliveryDispute
    {
        $inventoryRequest = InventoryRequest::withoutGlobalScopes()->create([
            'company_id' => $requester->company_id,
            'request_number' => $requestNumber,
            'requester_user_id' => $requester->id,
            'status' => 'awaiting_receipt',
        ]);

        $dispute = new DeliveryDispute();
        $dispute->forceFill([
            'company_id' => $requester->company_id,
            'inventory_request_id' => $inventoryRequest->id,
            'reported_by_user_id' => $requester->id,
            'status' => 'warehouse_pending',
            'reason_code' => 'damaged',
            'reported_at' => now(),
        ])->save();

        $dispute->setRelation('inventoryRequest', $inventoryRequest);

        return $dispute;
    }

    private function userFor(string $roleName): User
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
            'user_agent' => 'Workflow role access test',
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
