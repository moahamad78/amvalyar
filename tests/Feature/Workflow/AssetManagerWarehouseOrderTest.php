<?php

declare(strict_types=1);

namespace Tests\Feature\Workflow;

use App\Http\Middleware\EnsureAssetManagerReadyForApproval;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetMovementRequest;
use App\Models\AssetType;
use App\Models\Company;
use App\Models\InventoryRequest;
use App\Models\InventoryRequestAllocation;
use App\Models\InventoryRequestItem;
use App\Models\Workflow;
use App\Models\WorkflowInstanceStep;
use App\Models\WorkflowStep;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * The asset-manager step validates the assets the warehouse has selected, so
 * it must run after WAREHOUSE and its gate must open once those allocations
 * are approved. Previously it ran before the warehouse, which made the step
 * impossible to approve.
 *
 * The fixture is built here instead of borrowing the demo tenant, because
 * other feature tests may reset the database before this class runs.
 */
final class AssetManagerWarehouseOrderTest extends TestCase
{
    use DatabaseTransactions;

    public function test_every_inventory_workflow_places_asset_manager_after_warehouse(): void
    {
        $this->inventoryFixture();

        $workflows = Workflow::withoutGlobalScopes()
            ->where('process_type', 'inventory_request')
            ->get();

        self::assertNotEmpty($workflows);

        foreach ($workflows as $workflow) {
            $steps = WorkflowStep::query()
                ->where('workflow_id', $workflow->id)
                ->get()
                ->keyBy('code');

            if (! $steps->has('ASSET-MANAGER') || ! $steps->has('WAREHOUSE')) {
                continue;
            }

            self::assertLessThan(
                (int) $steps['ASSET-MANAGER']->sort_order,
                (int) $steps['WAREHOUSE']->sort_order,
                $workflow->code.': انتخاب انبار باید قبل از کنترل سرجمع‌دار اموال باشد.'
            );

            if ($steps->has('FINAL-WAREHOUSE-DELIVERY')) {
                self::assertLessThan(
                    (int) $steps['FINAL-WAREHOUSE-DELIVERY']->sort_order,
                    (int) $steps['ASSET-MANAGER']->sort_order,
                    $workflow->code.': کنترل سرجمع‌دار باید قبل از تحویل نهایی باشد.'
                );
            }
        }
    }

    public function test_asset_manager_gate_opens_after_warehouse_allocations_are_approved(): void
    {
        [, , $allocation, $step] = $this->inventoryFixture();

        $middleware = app(EnsureAssetManagerReadyForApproval::class);

        $response = $middleware->handle(
            $this->approvalRequest($step),
            fn () => response('gate-open')
        );

        self::assertSame('gate-open', $response->getContent());

        $allocation->delete();

        try {
            $middleware->handle(
                $this->approvalRequest($step),
                fn () => response('gate-open')
            );

            self::fail('مرحله سرجمع‌دار بدون تخصیص تأییدشده نباید قابل عبور باشد.');
        } catch (ValidationException $exception) {
            $messages = implode(' ', array_merge(...array_values($exception->errors())));

            self::assertStringContainsString('هیچ دارایی تأییدشده‌ای', $messages);
        }
    }

    /**
     * The asset-manager step also exists in the movement, disposal and repair
     * workflows. Those requests have no warehouse allocations, so the
     * inventory-only gate must let them through instead of failing.
     */
    public function test_asset_manager_gate_does_not_block_movement_workflows(): void
    {
        $suffix = Str::upper(Str::random(10));

        $company = Company::create([
            'name' => 'شرکت تست گردش عودت',
            'code' => 'AUDIT-RETURN-'.$suffix,
            'status' => 'active',
        ]);

        $workflow = Workflow::create([
            'company_id' => $company->id,
            'name' => 'استرداد اموال تست',
            'code' => 'AUDIT-RETURN-WF-'.$suffix,
            'process_type' => 'asset_return',
            'is_active' => true,
            'is_default' => true,
        ]);

        $assetManagerDefinition = WorkflowStep::create([
            'workflow_id' => $workflow->id,
            'name' => 'کنترل کاردکس اموال',
            'code' => 'ASSET-MANAGER',
            'step_type' => 'approval',
            'approver_type' => 'employee',
            'sort_order' => 30,
            'is_required' => true,
            'is_active' => true,
            'rejection_action' => 'return_previous',
            'due_hours' => 24,
        ]);

        /*
         * The gate returns before it resolves a non-inventory subject, so the
         * instance only needs to declare the movement process type. No movement
         * request row is created here on purpose.
         */
        $instanceId = DB::table('workflow_instances')->insertGetId([
            'company_id' => $company->id,
            'workflow_id' => $workflow->id,
            'workflow_name' => $workflow->name,
            'workflow_code' => $workflow->code,
            'process_type' => 'asset_return',
            'workflow_version' => 1,
            'subject_type' => AssetMovementRequest::class,
            'subject_id' => 1,
            'status' => 'pending',
            'started_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $stepId = DB::table('workflow_instance_steps')->insertGetId([
            'workflow_instance_id' => $instanceId,
            'workflow_step_id' => $assetManagerDefinition->id,
            'name' => $assetManagerDefinition->name,
            'code' => 'ASSET-MANAGER',
            'step_type' => 'approval',
            'approver_type' => 'employee',
            'sort_order' => 30,
            'is_required' => true,
            'rejection_action' => 'return_previous',
            'due_hours' => 24,
            'status' => 'pending',
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('workflow_instances')
            ->where('id', $instanceId)
            ->update(['current_step_id' => $stepId]);

        $middleware = app(EnsureAssetManagerReadyForApproval::class);

        $response = $middleware->handle(
            $this->approvalRequest(WorkflowInstanceStep::query()->findOrFail($stepId)),
            fn () => response('gate-open')
        );

        self::assertSame('gate-open', $response->getContent());
    }

    /**
     * The WAREHOUSE node also exists in the movement/return workflows, where
     * there is no allocation to choose. It used to render the inventory
     * allocation form and its «finalize» button for those steps, so the
     * warehouse had no way to approve or reject a returned asset.
     */
    public function test_warehouse_step_shows_generic_decision_buttons_for_movement_requests(): void
    {
        $blade = (string) file_get_contents(
            resource_path('views/approvals/show.blade.php')
        );

        self::assertStringContainsString(
            '@if($warehouseAllocationMode)',
            $blade,
            'رابط تخصیص انبار باید فقط برای درخواست کالا با تخصیص واقعی نمایش داده شود.'
        );

        self::assertStringNotContainsString(
            "@if(\$step->code === 'WAREHOUSE')",
            $blade,
            'مرحلهٔ انبار در درخواست جابه‌جایی یا استرداد نباید رابط تخصیص کالا را نشان دهد.'
        );
    }
    /**
     * @return array{0: Asset, 1: InventoryRequest, 2: InventoryRequestAllocation, 3: WorkflowInstanceStep}
     */
    private function inventoryFixture(): array
    {
        $suffix = Str::upper(Str::random(10));

        $company = Company::create([
            'name' => 'شرکت تست ترتیب مرحله‌ها',
            'code' => 'AUDIT-AM-'.$suffix,
            'status' => 'active',
        ]);

        $category = AssetCategory::create([
            'name' => 'دستهٔ تست ترتیب مرحله‌ها',
            'code' => 'AUDIT-AM-CAT-'.$suffix,
        ]);

        $assetType = AssetType::create([
            'company_id' => $company->id,
            'asset_category_id' => $category->id,
            'name' => 'نوع تست ترتیب مرحله‌ها',
            'code' => 'AUDIT-AM-TYPE-'.$suffix,
        ]);

        $workflow = Workflow::create([
            'company_id' => $company->id,
            'name' => 'گردش درخواست کالای تست',
            'code' => 'AUDIT-AM-INVENTORY-'.$suffix,
            'process_type' => 'inventory_request',
            'is_active' => true,
            'is_default' => true,
        ]);

        $warehouseDefinition = WorkflowStep::create([
            'workflow_id' => $workflow->id,
            'name' => 'انتخاب انبار',
            'code' => 'WAREHOUSE',
            'step_type' => 'approval',
            'approver_type' => 'employee',
            'sort_order' => 20,
            'is_required' => true,
            'is_active' => true,
            'rejection_action' => 'return_previous',
            'due_hours' => 24,
        ]);

        $assetManagerDefinition = WorkflowStep::create([
            'workflow_id' => $workflow->id,
            'name' => 'کنترل سرجمع‌دار اموال',
            'code' => 'ASSET-MANAGER',
            'step_type' => 'approval',
            'approver_type' => 'employee',
            'sort_order' => 30,
            'is_required' => true,
            'is_active' => true,
            'rejection_action' => 'return_previous',
            'due_hours' => 24,
        ]);

        $asset = Asset::create([
            'company_id' => $company->id,
            'asset_category_id' => $category->id,
            'asset_type_id' => $assetType->id,
            'asset_code' => 'AUDIT-AM-ASSET-'.$suffix,
            'title' => 'دارایی تست ترتیب مرحله‌ها',
            'is_active' => true,
        ]);

        $inventoryRequest = InventoryRequest::create([
            'company_id' => $company->id,
            'request_number' => 'AUDIT-AM-ORDER-'.$suffix,
            'status' => 'in_approval',
        ]);

        $item = InventoryRequestItem::create([
            'inventory_request_id' => $inventoryRequest->id,
            'item_name' => 'کالای تست ترتیب مرحله‌ها',
            'requested_quantity' => 1,
            'approved_quantity' => 1,
            'status' => 'approved',
        ]);

        $allocation = InventoryRequestAllocation::create([
            'company_id' => $company->id,
            'inventory_request_id' => $inventoryRequest->id,
            'inventory_request_item_id' => $item->id,
            'asset_id' => $asset->id,
            'status' => 'approved',
            'approved_at' => now(),
        ]);

        $instanceId = DB::table('workflow_instances')->insertGetId([
            'company_id' => $company->id,
            'workflow_id' => $workflow->id,
            'workflow_name' => $workflow->name,
            'workflow_code' => $workflow->code,
            'process_type' => 'inventory_request',
            'workflow_version' => $workflow->version ?? 1,
            'subject_type' => InventoryRequest::class,
            'subject_id' => $inventoryRequest->id,
            'status' => 'pending',
            'started_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('workflow_instance_steps')->insert([
            'workflow_instance_id' => $instanceId,
            'workflow_step_id' => $warehouseDefinition->id,
            'name' => $warehouseDefinition->name,
            'code' => 'WAREHOUSE',
            'step_type' => 'approval',
            'approver_type' => 'employee',
            'approver_reference_id' => $warehouseDefinition->approver_reference_id,
            'sort_order' => (int) $warehouseDefinition->sort_order,
            'is_required' => true,
            'rejection_action' => 'return_previous',
            'due_hours' => 24,
            'status' => 'approved',
            'acted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $assetManagerId = DB::table('workflow_instance_steps')->insertGetId([
            'workflow_instance_id' => $instanceId,
            'workflow_step_id' => $assetManagerDefinition->id,
            'name' => $assetManagerDefinition->name,
            'code' => 'ASSET-MANAGER',
            'step_type' => 'approval',
            'approver_type' => 'employee',
            'approver_reference_id' => $assetManagerDefinition->approver_reference_id,
            'sort_order' => (int) $assetManagerDefinition->sort_order,
            'is_required' => true,
            'rejection_action' => 'return_previous',
            'due_hours' => 24,
            'status' => 'pending',
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('workflow_instances')
            ->where('id', $instanceId)
            ->update(['current_step_id' => $assetManagerId]);

        return [
            $asset,
            $inventoryRequest,
            $allocation,
            WorkflowInstanceStep::query()->findOrFail($assetManagerId),
        ];
    }

    private function approvalRequest(WorkflowInstanceStep $step): Request
    {
        $request = Request::create('/approvals/'.$step->id.'/act', 'POST', ['action' => 'approve']);

        $request->setRouteResolver(
            fn () => new class($step)
            {
                public function __construct(private readonly WorkflowInstanceStep $step)
                {
                }

                public function parameter(string $name, mixed $default = null): mixed
                {
                    return $name === 'step' ? $this->step : $default;
                }
            }
        );

        return $request;
    }
}
