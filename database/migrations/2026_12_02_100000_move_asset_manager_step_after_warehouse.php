<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The ASSET-MANAGER step validates the real assets the warehouse picked
     * (approved allocations, completeness, asset code), but it used to be
     * ordered before WAREHOUSE, where those allocations are created. The step
     * was therefore impossible to approve and every request stalled there.
     *
     * This migration swaps the two step positions for inventory workflows and
     * repairs requests that are already stuck on the unreachable step by
     * handing them back to the warehouse selection.
     */
    public function up(): void
    {
        if (! Schema::hasTable('workflows') || ! Schema::hasTable('workflow_steps')) {
            return;
        }

        DB::transaction(function (): void {
            $workflowIds = DB::table('workflows')
                ->where('process_type', 'inventory_request')
                ->pluck('id');

            foreach ($workflowIds as $workflowId) {
                $this->swapDefinitionOrder((int) $workflowId);

                if (
                    Schema::hasTable('workflow_instances')
                    && Schema::hasTable('workflow_instance_steps')
                ) {
                    $this->repairStuckInstances((int) $workflowId);
                }
            }
        });
    }

    public function down(): void
    {
        // The previous order is the defect this migration removes; rolling
        // back must not lock the asset-manager step again.
    }

    private function swapDefinitionOrder(int $workflowId): void
    {
        $assetManager = DB::table('workflow_steps')
            ->where('workflow_id', $workflowId)
            ->where('code', 'ASSET-MANAGER')
            ->first();

        $warehouse = DB::table('workflow_steps')
            ->where('workflow_id', $workflowId)
            ->where('code', 'WAREHOUSE')
            ->first();

        if ($assetManager === null || $warehouse === null) {
            return;
        }

        if ((int) $assetManager->sort_order >= (int) $warehouse->sort_order) {
            return;
        }

        DB::table('workflow_steps')
            ->where('id', $assetManager->id)
            ->update(['sort_order' => (int) $warehouse->sort_order, 'updated_at' => now()]);

        DB::table('workflow_steps')
            ->where('id', $warehouse->id)
            ->update(['sort_order' => (int) $assetManager->sort_order, 'updated_at' => now()]);
    }

    private function repairStuckInstances(int $workflowId): void
    {
        $instanceIds = DB::table('workflow_instances')
            ->where('workflow_id', $workflowId)
            ->where('status', 'pending')
            ->pluck('id');

        foreach ($instanceIds as $instanceId) {
            $instance = DB::table('workflow_instances')->where('id', $instanceId)->first();

            if ($instance === null) {
                continue;
            }

            $assetManager = DB::table('workflow_instance_steps')
                ->where('workflow_instance_id', $instanceId)
                ->where('code', 'ASSET-MANAGER')
                ->first();

            $warehouse = DB::table('workflow_instance_steps')
                ->where('workflow_instance_id', $instanceId)
                ->where('code', 'WAREHOUSE')
                ->first();

            if ($assetManager === null || $warehouse === null) {
                continue;
            }

            /*
             * Only the deadlock state: the asset-manager step is the current
             * pending step while the warehouse has never acted on the request.
             */
            if (
                (int) $instance->current_step_id !== (int) $assetManager->id
                || $assetManager->status !== 'pending'
                || $warehouse->status !== 'waiting'
            ) {
                continue;
            }

            if (
                $instance->subject_id !== null
                && DB::table('inventory_request_allocations')
                    ->where('inventory_request_id', $instance->subject_id)
                    ->where('status', 'approved')
                    ->exists()
            ) {
                continue;
            }

            $actor = $this->resolveActor($warehouse);

            if ($actor === null) {
                continue;
            }

            DB::table('workflow_instance_steps')
                ->where('id', $warehouse->id)
                ->update([
                    'status' => 'pending',
                    'resolved_user_id' => $actor['user_id'],
                    'resolved_employee_id' => $actor['employee_id'],
                    'activated_at' => now(),
                    'due_at' => $warehouse->due_hours !== null
                        ? now()->addHours((int) $warehouse->due_hours)
                        : null,
                    'sort_order' => (int) $assetManager->sort_order,
                    'updated_at' => now(),
                ]);

            DB::table('workflow_instance_steps')
                ->where('id', $assetManager->id)
                ->update([
                    'status' => 'waiting',
                    'resolved_user_id' => null,
                    'resolved_employee_id' => null,
                    'activated_at' => null,
                    'due_at' => null,
                    'sort_order' => (int) $warehouse->sort_order,
                    'updated_at' => now(),
                ]);

            DB::table('workflow_instances')
                ->where('id', $instanceId)
                ->update([
                    'current_step_id' => $warehouse->id,
                    'status' => 'pending',
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * @return array{user_id: int|null, employee_id: int|null}|null
     */
    private function resolveActor(object $step): ?array
    {
        if ($step->approver_type !== 'employee' || $step->approver_reference_id === null) {
            return null;
        }

        $employee = DB::table('employees')
            ->where('id', $step->approver_reference_id)
            ->where('is_active', true)
            ->first();

        if ($employee === null) {
            return null;
        }

        return [
            'employee_id' => (int) $employee->id,
            'user_id' => $employee->user_id !== null ? (int) $employee->user_id : null,
        ];
    }
};
