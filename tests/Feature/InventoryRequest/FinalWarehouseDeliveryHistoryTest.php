<?php

declare(strict_types=1);

namespace Tests\Feature\InventoryRequest;

use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Employee;
use App\Models\InventoryRequest;
use App\Models\InventoryRequestAllocation;
use App\Models\InventoryRequestItem;
use App\Models\Site;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowInstance;
use App\Models\WorkflowInstanceStep;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The warehouse actor keeps the record of what they delivered: a read-only
 * history and a printable receipt. Nothing in that flow may mutate the
 * completed delivery.
 */
final class FinalWarehouseDeliveryHistoryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_completed_delivery_is_read_only_visible_and_printable_for_its_warehouse_actor(): void
    {
        [$warehouse, $warehouseEmployee] = $this->actor('kimia.warehouse.supervisor');
        [$requester] = $this->actor('kimia.commercial.manager');

        [$step, $inventoryRequest, $asset] = $this->completedDelivery(
            $warehouse,
            $warehouseEmployee,
            $requester
        );

        $this->loginAs($warehouse);

        $this->get(route('final-warehouse-deliveries.history'))
            ->assertOk()
            ->assertSee($inventoryRequest->request_number)
            ->assertSee('تحویل‌شده');

        $this->get(route('final-warehouse-deliveries.receipt', $step))
            ->assertOk()
            ->assertSee($inventoryRequest->request_number)
            ->assertSee($asset->asset_code)
            ->assertSee('رسید تحویل کالا')
            ->assertDontSee('method="POST"', false);
    }

    public function test_completed_delivery_is_hidden_from_a_user_who_did_not_deliver_it(): void
    {
        [$warehouse, $warehouseEmployee] = $this->actor('kimia.warehouse.supervisor');
        [$requester] = $this->actor('kimia.commercial.manager');

        [$step, $inventoryRequest] = $this->completedDelivery(
            $warehouse,
            $warehouseEmployee,
            $requester
        );

        $this->loginAs($requester);

        $this->get(route('final-warehouse-deliveries.history'))
            ->assertOk()
            ->assertDontSee($inventoryRequest->request_number);

        $this->get(route('final-warehouse-deliveries.receipt', $step))
            ->assertForbidden();
    }

    public function test_the_workspace_stays_in_the_menu_for_a_warehouse_actor_with_nothing_pending(): void
    {
        [$warehouse] = $this->actor('kimia.warehouse.supervisor');

        $this->loginAs($warehouse);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('final-warehouse-deliveries.index'), false)
            ->assertSee('تحویل نهایی انبار');
    }

    /**
     * @return array{0: WorkflowInstanceStep, 1: InventoryRequest, 2: Asset}
     */
    private function completedDelivery(
        User $warehouse,
        Employee $warehouseEmployee,
        User $requester
    ): array {
        $companyId = (int) $requester->company_id;

        $requesterEmployee = Employee::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('user_id', $requester->id)
            ->firstOrFail();

        $site = Site::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->firstOrFail();

        $assetType = AssetType::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->firstOrFail();

        $asset = Asset::withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'asset_category_id' => $assetType->asset_category_id,
            'asset_type_id' => $assetType->id,
            'asset_code' => 'HIST-' . strtoupper(bin2hex(random_bytes(4))),
            'title' => 'دارایی نمونهٔ تاریخچهٔ تحویل',
            'serial_number' => 'HIST-SERIAL',
            'status' => 'assigned',
            'custody_type' => 'employee',
            'custody_user_id' => $requester->id,
            'custody_employee_id' => $requesterEmployee->id,
            'current_site_id' => $site->id,
            'is_active' => true,
        ]);

        $inventoryRequest = InventoryRequest::withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'request_number' => 'AUDIT-HISTORY-' . strtoupper(bin2hex(random_bytes(3))),
            'requester_user_id' => $requester->id,
            'requester_employee_id' => $requesterEmployee->id,
            'site_id' => $site->id,
            'delivery_target_type' => 'employee',
            'status' => 'fulfilled',
            'purpose' => 'آزمون تاریخچهٔ تحویل نهایی',
            'submitted_at' => now()->subDay(),
            'approved_at' => now()->subDay(),
            'fulfilled_at' => now(),
        ]);

        $item = InventoryRequestItem::query()->create([
            'inventory_request_id' => $inventoryRequest->id,
            'asset_category_id' => $assetType->asset_category_id,
            'asset_type_id' => $assetType->id,
            'item_code' => 'AUDIT-HISTORY-ITEM',
            'item_name' => 'قلم نمونهٔ تاریخچه',
            'unit' => 'عدد',
            'requested_quantity' => 1,
            'approved_quantity' => 1,
            'fulfilled_quantity' => 1,
            'status' => 'fulfilled',
            'sort_order' => 1,
        ]);

        $instance = WorkflowInstance::withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'workflow_id' => Workflow::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->value('id'),
            'workflow_name' => 'تاریخچهٔ تحویل نهایی',
            'workflow_code' => 'AUDIT-INVENTORY-HISTORY',
            'process_type' => 'inventory_request',
            'workflow_version' => 1,
            'subject_type' => InventoryRequest::class,
            'subject_id' => $inventoryRequest->id,
            'requester_user_id' => $requester->id,
            'requester_employee_id' => $requesterEmployee->id,
            'status' => 'completed',
            'started_at' => now()->subDay(),
            'completed_at' => now(),
        ]);

        $step = WorkflowInstanceStep::query()->create([
            'workflow_instance_id' => $instance->id,
            'workflow_step_id' => null,
            'name' => 'تحویل فیزیکی نهایی انبار',
            'code' => 'FINAL-WAREHOUSE-DELIVERY',
            'step_type' => 'action',
            'approver_type' => 'user',
            'approver_reference_id' => $warehouse->id,
            'sort_order' => 40,
            'is_required' => true,
            'rejection_action' => 'terminate',
            'resolved_user_id' => $warehouse->id,
            'resolved_employee_id' => $warehouseEmployee->id,
            'status' => 'approved',
            'activated_at' => now()->subHour(),
            'acted_at' => now(),
            'acted_by_user_id' => $warehouse->id,
            'acted_by_employee_id' => $warehouseEmployee->id,
        ]);

        $inventoryRequest->update([
            'workflow_instance_id' => $instance->id,
        ]);

        InventoryRequestAllocation::query()->create([
            'company_id' => $companyId,
            'inventory_request_id' => $inventoryRequest->id,
            'inventory_request_item_id' => $item->id,
            'asset_id' => $asset->id,
            'status' => 'delivered',
            'reserved_by_user_id' => $warehouse->id,
            'reserved_by_employee_id' => $warehouseEmployee->id,
            'reserved_at' => now()->subHour(),
            'approved_at' => now()->subHour(),
            'delivered_at' => now(),
            'receipt_confirmed_at' => now(),
        ]);

        return [$step, $inventoryRequest, $asset];
    }

    /**
     * @return array{0: User, 1: Employee}
     */
    private function actor(string $username): array
    {
        $user = User::withoutGlobalScopes()
            ->where('username', $username)
            ->firstOrFail();

        $employee = Employee::withoutGlobalScopes()
            ->where('company_id', $user->company_id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        return [$user, $employee];
    }

    private function loginAs(User $user): void
    {
        $sessionId = (string) Str::uuid();

        DB::table('login_sessions')->insert([
            'session_id' => $sessionId,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Final warehouse delivery history test',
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
