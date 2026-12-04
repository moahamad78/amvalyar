<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Employee;
use App\Models\InventoryRequest;
use App\Models\InventoryRequestAllocation;
use App\Models\InventoryRequestItem;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowInstanceStep;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

final class FinalWarehouseDeliveryController extends Controller
{
    public function index(
        Request $request
    ): View {

        $user =
            $request->user();

        $employee =
            $this->resolveEmployee(
                $user
            );


        $steps =
            WorkflowInstanceStep::query()
                ->where(
                    'code',
                    'FINAL-WAREHOUSE-DELIVERY'
                )
                ->where(
                    'status',
                    'pending'
                )
                ->orderBy(
                    'activated_at'
                )
                ->orderBy('id')
                ->get()
                ->filter(
                    function (
                        WorkflowInstanceStep $step
                    ) use (
                        $user,
                        $employee
                    ): bool {

                        if (
                            !$this->actorMatches(
                                $user,
                                $employee,
                                $step
                            )
                        ) {
                            return false;
                        }


                        $instance =
                            WorkflowInstance::withoutGlobalScopes()
                                ->find(
                                    $step->workflow_instance_id
                                );


                        return
                            $instance !== null
                            &&
                            $instance->subject_type
                            ===
                            InventoryRequest::class
                            &&
                            $instance->subject_id !== null
                            &&
                            (int) $instance->current_step_id
                            ===
                            (int) $step->id;
                    }
                )
                ->values();


        $rows =
            $steps->map(
                function (
                    WorkflowInstanceStep $step
                ): array {

                    $instance =
                        WorkflowInstance::withoutGlobalScopes()
                            ->findOrFail(
                                $step->workflow_instance_id
                            );


                    $inventoryRequest =
                        InventoryRequest::withoutGlobalScopes()
                            ->with([
                                'requesterEmployee',
                                'requesterUser',
                                'site',
                                'department',
                                'targetSite',
                                'targetDepartment',
                                'targetLocation',
                            ])
                            ->findOrFail(
                                $instance->subject_id
                            );


                    $allocations =
                        InventoryRequestAllocation::query()
                            ->where(
                                'inventory_request_id',
                                $inventoryRequest->id
                            )
                            ->where(
                                'status',
                                'approved'
                            )
                            ->get();


                    return [

                        'step' =>
                            $step,

                        'instance' =>
                            $instance,

                        'request' =>
                            $inventoryRequest,

                        'asset_count' =>
                            $allocations->count(),
                    ];
                }
            );


        return view(
            'final_warehouse_deliveries.index',
            compact(
                'rows'
            )
        );
    }


    public function show(
        Request $request,
        WorkflowInstanceStep $step
    ): View {

        $user =
            $request->user();

        $employee =
            $this->resolveEmployee(
                $user
            );


        $this->ensureCanView(
            $user,
            $employee,
            $step
        );


        $instance =
            WorkflowInstance::withoutGlobalScopes()
                ->findOrFail(
                    $step->workflow_instance_id
                );


        if (
            $instance->subject_type
            !==
            InventoryRequest::class
            ||
            $instance->subject_id
            ===
            null
        ) {
            abort(404);
        }


        $inventoryRequest =
            InventoryRequest::withoutGlobalScopes()
                ->with([
                    'requesterEmployee',
                    'requesterUser',
                    'site',
                    'department',
                    'targetSite',
                    'targetDepartment',
                    'targetLocation',
                ])
                ->findOrFail(
                    $instance->subject_id
                );


        $rows =
            $this->allocationRows(
                $inventoryRequest,
                'approved'
            );


        return view(
            'final_warehouse_deliveries.show',
            compact(
                'step',
                'instance',
                'inventoryRequest',
                'rows'
            )
        );
    }


    public function history(
        Request $request
    ): View {

        $user =
            $request->user();

        $employee =
            $this->resolveEmployee(
                $user
            );


        $steps =
            WorkflowInstanceStep::query()
                ->where(
                    'code',
                    'FINAL-WAREHOUSE-DELIVERY'
                )
                ->where(
                    'status',
                    'approved'
                )
                ->with('instance')
                ->orderByDesc('acted_at')
                ->orderByDesc('id')
                ->limit(100)
                ->get()
                ->filter(
                    function (
                        WorkflowInstanceStep $step
                    ) use (
                        $user,
                        $employee
                    ): bool {

                        $instance =
                            $this->completedDeliveryInstance(
                                $step
                            );


                        return
                            $instance !== null
                            &&
                            $this->isSameCompany(
                                $user,
                                $instance
                            )
                            &&
                            $this->actorMatches(
                                $user,
                                $employee,
                                $step
                            );
                    }
                )
                ->values();


        $instances =
            WorkflowInstance::withoutGlobalScopes()
                ->whereIn(
                    'id',
                    $steps->pluck('workflow_instance_id')
                )
                ->get()
                ->keyBy('id');


        $requests =
            InventoryRequest::withoutGlobalScopes()
                ->with([
                    'requesterEmployee',
                    'requesterUser',
                    'targetSite',
                    'targetDepartment',
                    'targetLocation',
                ])
                ->whereIn(
                    'id',
                    $instances
                        ->pluck('subject_id')
                        ->filter()
                )
                ->get()
                ->keyBy('id');


        $deliveredCounts =
            InventoryRequestAllocation::withoutGlobalScopes()
                ->whereIn(
                    'inventory_request_id',
                    $requests->keys()
                )
                ->where(
                    'status',
                    'delivered'
                )
                ->selectRaw(
                    'inventory_request_id, COUNT(*) as total'
                )
                ->groupBy('inventory_request_id')
                ->pluck('total', 'inventory_request_id');


        $rows =
            $steps
                ->map(
                    function (
                        WorkflowInstanceStep $step
                    ) use (
                        $instances,
                        $requests,
                        $deliveredCounts
                    ): array {

                        $inventoryRequest =
                            $requests->get(
                                $instances
                                    ->get(
                                        $step->workflow_instance_id
                                    )
                                    ?->subject_id
                            );


                        return [
                            'step' =>
                                $step,

                            'request' =>
                                $inventoryRequest,

                            'asset_count' =>
                                (int) (
                                    $deliveredCounts[
                                        $inventoryRequest?->id
                                    ]
                                    ?? 0
                                ),
                        ];
                    }
                )
                ->filter(
                    fn (array $row): bool =>
                        $row['request'] !== null
                )
                ->values();


        return view(
            'final_warehouse_deliveries.history',
            compact('rows')
        );
    }


    /**
     * رسید تحویل تکمیل‌شده؛ فقط‌خواندنی و بدون هیچ مسیر تغییردهنده.
     */
    public function receipt(
        Request $request,
        WorkflowInstanceStep $step
    ): View {

        $user =
            $request->user();

        $employee =
            $this->resolveEmployee(
                $user
            );


        $instance =
            $this->completedDeliveryInstance(
                $step
            );


        if (
            $instance === null
            ||
            !$this->isSameCompany(
                $user,
                $instance
            )
        ) {
            abort(404);
        }


        if (
            !$this->actorMatches(
                $user,
                $employee,
                $step
            )
        ) {
            abort(403);
        }


        $inventoryRequest =
            InventoryRequest::withoutGlobalScopes()
                ->with([
                    'requesterEmployee',
                    'requesterUser',
                    'site',
                    'department',
                    'targetSite',
                    'targetDepartment',
                    'targetLocation',
                    'company',
                ])
                ->findOrFail(
                    $instance->subject_id
                );


        $rows =
            $this->allocationRows(
                $inventoryRequest,
                'delivered'
            );


        $step->loadMissing([
            'actedByUser',
            'actedByEmployee',
        ]);


        return view(
            'final_warehouse_deliveries.receipt',
            [
                'step' =>
                    $step,

                'inventoryRequest' =>
                    $inventoryRequest,

                'rows' =>
                    $rows,

                'deliveredAt' =>
                    JalaliDate::dateTime(
                        $step->acted_at
                    ),
            ]
        );
    }


    private function completedDeliveryInstance(
        WorkflowInstanceStep $step
    ): ?WorkflowInstance {

        if (
            $step->code
            !==
            'FINAL-WAREHOUSE-DELIVERY'
            ||
            $step->status
            !==
            'approved'
        ) {
            return null;
        }


        $instance =
            $step->instance;


        if (
            $instance === null
            ||
            $instance->subject_type
            !==
            InventoryRequest::class
            ||
            $instance->subject_id
            ===
            null
        ) {
            return null;
        }


        return $instance;
    }


    private function isSameCompany(
        User $user,
        WorkflowInstance $instance
    ): bool {

        return
            $user->isSuperAdmin()
            ||
            (int) $instance->company_id
            ===
            (int) $user->company_id;
    }


    private function allocationRows(
        InventoryRequest $inventoryRequest,
        string $status
    ): Collection {

        $allocations =
            InventoryRequestAllocation::query()
                ->where(
                    'inventory_request_id',
                    $inventoryRequest->id
                )
                ->where(
                    'status',
                    $status
                )
                ->orderBy('id')
                ->get();


        $assets =
            Asset::withoutGlobalScopes()
                ->whereIn(
                    'id',
                    $allocations
                        ->pluck('asset_id')
                        ->filter()
                )
                ->with([
                    'category',
                    'assetType',
                ])
                ->get()
                ->keyBy('id');


        $requestItems =
            InventoryRequestItem::query()
                ->whereIn(
                    'id',
                    $allocations
                        ->pluck(
                            'inventory_request_item_id'
                        )
                        ->filter()
                )
                ->get()
                ->keyBy('id');


        return $allocations
            ->map(
                function (
                    InventoryRequestAllocation $allocation
                ) use (
                    $assets,
                    $requestItems
                ): array {

                    return [

                        'allocation' =>
                            $allocation,

                        'asset' =>
                            $assets->get(
                                (int) $allocation->asset_id
                            ),

                        'request_item' =>
                            $requestItems->get(
                                (int) $allocation
                                    ->inventory_request_item_id
                            ),
                    ];
                }
            );
    }


    private function ensureCanView(
        User $user,
        ?Employee $employee,
        WorkflowInstanceStep $step
    ): void {

        if (
            $step->code
            !==
            'FINAL-WAREHOUSE-DELIVERY'
            ||
            $step->status
            !==
            'pending'
        ) {
            abort(404);
        }


        $instance =
            WorkflowInstance::withoutGlobalScopes()
                ->findOrFail(
                    $step->workflow_instance_id
                );


        if (
            (int) $instance->current_step_id
            !==
            (int) $step->id
        ) {
            abort(404);
        }


        if (
            !$user->isSuperAdmin()
            &&
            (int) $instance->company_id
            !==
            (int) $user->company_id
        ) {
            abort(404);
        }


        if (
            !$this->actorMatches(
                $user,
                $employee,
                $step
            )
        ) {
            abort(403);
        }
    }


    private function actorMatches(
        User $user,
        ?Employee $employee,
        WorkflowInstanceStep $step
    ): bool {

        if (
            $user->isSuperAdmin()
        ) {
            return true;
        }


        $userMatches =
            $step->resolved_user_id
            !==
            null
            &&
            (int) $step->resolved_user_id
            ===
            (int) $user->id;


        $employeeMatches =
            $employee
            !==
            null
            &&
            $step->resolved_employee_id
            !==
            null
            &&
            (int) $step->resolved_employee_id
            ===
            (int) $employee->id;


        return
            $userMatches
            ||
            $employeeMatches;
    }


    private function resolveEmployee(
        User $user
    ): ?Employee {

        if (
            $user->company_id
            ===
            null
        ) {
            return null;
        }


        return Employee::withoutGlobalScopes()
            ->where(
                'company_id',
                $user->company_id
            )
            ->where(
                'user_id',
                $user->id
            )
            ->first();
    }
}