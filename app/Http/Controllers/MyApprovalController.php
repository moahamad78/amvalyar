<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\WorkflowActionRequest;
use App\Http\Requests\WarehouseAllocationRequest;
use App\Models\AssetMovementRequest;
use App\Models\AssetRepairRequest;
use App\Models\Employee;
use App\Models\InventoryRequest;
use App\Models\InventoryRequestAllocation;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowInstanceStep;
use App\Services\InventoryAssetAllocationService;
use App\Services\WorkflowInstanceGraphService;
use App\Services\WorkflowRuntimeService;
use App\Services\WorkflowStepClaimService;
use App\Services\WarehouseSpecialistGateService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class MyApprovalController extends Controller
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


        $query =
            WorkflowInstanceStep::query()
                ->with([
                    'instance',
                    'instance.requesterEmployee',
                    'resolvedEmployee',
                    'resolvedUser',
                    'claimedByUser',
                ])
                ->where(
                    'status',
                    'pending'
                );


        /*
         * کارتابل فقط برای کاربری معنا دارد که مجوز اقدام روی تأییدها را
         * دارد؛ با approvals.view تنها، دکمه‌های صفحه به ۴۰۳ می‌رسیدند.
         */
        if (
            ! $user->hasPermission(
                WorkflowStepClaimService::APPROVAL_PERMISSION
            )
        ) {
            $query->whereRaw('1 = 0');
        }


        /*
        |--------------------------------------------------------------------------
        | Tenant
        |--------------------------------------------------------------------------
        */

        if (
            !$user->isSuperAdmin()
        ) {

            $query->whereHas(
                'instance',
                function ($query) use ($user): void {

                    $query->where(
                        'company_id',
                        $user->company_id
                    );
                }
            );
        }


        /*
        |--------------------------------------------------------------------------
        | My Approvals Only
        |--------------------------------------------------------------------------
        */

        $query->where(
            function ($query) use (
                $user,
                $employee
            ): void {

                $query->where(
                    'resolved_user_id',
                    $user->id
                );

                if ($employee !== null) {

                    $query->orWhere(
                        'resolved_employee_id',
                        $employee->id
                    );
                }

                if ($user->role_id !== null) {

                    $query->orWhere(
                        fn ($roleQueue) =>
                            $roleQueue->pendingForRoleQueue($user)
                    );
                }
            }
        );


        $steps =
            $query
                ->orderBy('due_at')
                ->orderBy('activated_at')
                ->paginate(20);


        return view(
            'approvals.index',
            compact(
                'steps',
                'employee'
            )
        );
    }


    public function show(
        Request $request,
        WorkflowInstanceStep $step,
        WorkflowInstanceGraphService $instanceGraphService,
        WorkflowRuntimeService $runtimeService
    ): View {

        $user =
            $request->user();


        $employee =
            $this->resolveEmployee(
                $user
            );


        $this->ensureCanAct(
            $user,
            $employee,
            $step
        );


        $step->load([
            'instance',
            'instance.requesterEmployee',
            'instance.requesterUser',
            'instance.actions',
            'instance.steps',
            'resolvedEmployee',
            'resolvedUser',
        ]);


        /*
        |--------------------------------------------------------------------------
        | Subject
        |--------------------------------------------------------------------------
        */

        /*
        |--------------------------------------------------------------------------
        | Subject
        |--------------------------------------------------------------------------
        |
        | کارتابل عمومی فقط موضوع درخواست کالا را نشان می‌داد و تأییدکنندهٔ
        | انتقال، عودت، اسقاط یا تعمیر هیچ اطلاعی از دارایی و علت نداشت.
        */

        $inventoryRequest =
            $this->findSubject(
                $step->instance,
                InventoryRequest::class,
                [
                    'items',
                    'site',
                    'department',
                    'requesterEmployee',
                    'requesterUser',
                ]
            );


        $movementRequest =
            $this->findSubject(
                $step->instance,
                AssetMovementRequest::class,
                [
                    'asset',
                    'targetEmployee',
                    'targetUser',
                    'requesterEmployee',
                    'requesterUser',
                ]
            );


        $repairRequest =
            $this->findSubject(
                $step->instance,
                AssetRepairRequest::class,
                [
                    'asset',
                    'requesterEmployee',
                    'requesterUser',
                ]
            );

        $canEditItemDecision =
            $inventoryRequest !== null
            &&
            $step->code === 'DIRECT-MANAGER'
            &&
            $step->status === 'pending';


        /*
        |--------------------------------------------------------------------------
        | Warehouse Allocation
        |--------------------------------------------------------------------------
        */

        $warehouseAllocationMode =
            $inventoryRequest !== null
            &&
            $step->code === 'WAREHOUSE'
            &&
            $step->status === 'pending';


        $warehouseAvailableAssets =
            collect();


        $warehouseAllocations =
            collect();


        if ($warehouseAllocationMode) {

            $allocationService =
                app(
                    InventoryAssetAllocationService::class
                );


            $warehouseAvailableAssets =
                $allocationService
                    ->availableAssets(
                        (int) $inventoryRequest->company_id,
                        $inventoryRequest->site_id !== null
                            ? (int) $inventoryRequest->site_id
                            : null,
                        $user
                    )
                    ->with('category')
                    ->get();


            $warehouseAllocations =
                InventoryRequestAllocation::query()
                    ->with([
                        'asset.category',
                    ])
                    ->where(
                        'inventory_request_id',
                        $inventoryRequest->id
                    )
                    ->whereIn(
                        'status',
                        [
                            'reserved',
                            'approved',
                        ]
                    )
                    ->get()
                    ->groupBy(
                        'inventory_request_item_id'
                    );
        }


        /*
        |--------------------------------------------------------------------------
        | Requester Receipt / Delivery Dispute
        |--------------------------------------------------------------------------
        */

        $requesterReceiptAllocations =
            collect();

        if (
            $inventoryRequest !== null
            &&
            $step->code === 'REQUESTER-RECEIPT'
            &&
            $step->status === 'pending'
        ) {
            $requesterReceiptAllocations =
                InventoryRequestAllocation::query()
                    ->with([
                        'asset.category',
                        'requestItem',
                    ])
                    ->where(
                        'inventory_request_id',
                        $inventoryRequest->id
                    )
                    ->where(
                        'status',
                        'delivered'
                    )
                    ->orderBy('id')
                    ->get();
        }


        $transitionOptions =
            $instanceGraphService->transitionOptions(
                $step->instance,
                $step
            );


        /*
        |--------------------------------------------------------------------------
        | Rejection Choices
        |--------------------------------------------------------------------------
        |
        | مرحله می‌تواند چند رفتار رد داشته باشد؛ تأییدکننده یکی را انتخاب
        | می‌کند. برای «انتخاب مرحله» فهرست مرحله‌های همین گردش را هم می‌دهیم.
        */

        $rejectionChoices =
            $runtimeService->rejectionChoices(
                $step
            );


        $returnStepOptions =
            $step->instance->steps
                ->where(
                    'id',
                    '!=',
                    $step->id
                )
                ->sortBy(
                    [
                        ['sort_order', 'asc'],
                        ['id', 'asc'],
                    ]
                )
                ->values();


        /*
        |--------------------------------------------------------------------------
        | Chosen branch of a role_all step
        |--------------------------------------------------------------------------
        |
        | امضای میانی مرحلهٔ «همهٔ نقش» شاخه را روی همان مرحله نگه می‌دارد.
        | امضاکنندهٔ بعدی باید همان شاخه را ببیند؛ انتخاب‌گر آزاد باعث می‌شد
        | شاخهٔ دیگری بزند، پاسخ اعتبارسنجی بگیرد و امضایش ثبت نشود.
        */

        $chosenTransition =
            null;


        if (
            $step->approval_mode
            ===
            WorkflowStepClaimService::MODE_ROLE_ALL
            &&
            filled(
                $step->outcome_key
            )
        ) {

            $chosenKey =
                (string) $step->outcome_key;

            $chosenLabel =
                $chosenKey;


            foreach ($transitionOptions as $transition) {

                if (
                    $transition['key']
                    ===
                    $chosenKey
                ) {

                    $chosenLabel =
                        $transition['label'];

                    break;
                }
            }


            $chosenTransition = [
                'key' =>
                    $chosenKey,

                'label' =>
                    $chosenLabel,
            ];
        }


        return view(
            'approvals.show',
            compact(
                'step',
                'employee',
                'inventoryRequest',
                'movementRequest',
                'repairRequest',
                'canEditItemDecision',
                'warehouseAllocationMode',
                'warehouseAvailableAssets',
                'warehouseAllocations',
                'requesterReceiptAllocations',
                'transitionOptions',
                'chosenTransition',
                'rejectionChoices',
                'returnStepOptions'
            )
        );
    }


    public function act(
        WorkflowActionRequest $request,
        WorkflowInstanceStep $step,
        WorkflowRuntimeService $runtimeService
    ): RedirectResponse {

        $user =
            $request->user();


        $employee =
            $this->resolveEmployee(
                $user
            );


        $this->ensureCanAct(
            $user,
            $employee,
            $step
        );


        $instance =
            WorkflowInstance::withoutGlobalScopes()
                ->findOrFail(
                    $step->workflow_instance_id
                );


        $action =
            $request->string(
                'action'
            )->toString();


        $comment =
            $request->filled('comment')
                ? $request->string(
                    'comment'
                )->toString()
                : null;


        $transitionKey =
            $request->filled('transition_key')
                ? $request->string(
                    'transition_key'
                )->trim()->toString()
                : null;


        $rejectionAction =
            $request->filled('rejection_action')
                ? $request->string(
                    'rejection_action'
                )->toString()
                : null;


        $returnStepId =
            $request->filled('return_step_id')
                ? (int) $request->input(
                    'return_step_id'
                )
                : null;


        return DB::transaction(
            function () use (
                $request,
                $step,
                $instance,
                $runtimeService,
                $employee,
                $user,
                $action,
                $comment,
                $transitionKey,
                $rejectionAction,
                $returnStepId
            ): RedirectResponse {

                /*
                |--------------------------------------------------------------------------
                | Inventory Request Item Decision
                |--------------------------------------------------------------------------
                |
                | فقط مدیر مستقیم هنگام Approve می‌تواند مقدار تأییدشده
                | اقلام را مشخص کند.
                |
                */

                if (
                    $action === 'approve'
                    &&
                    $step->code === 'DIRECT-MANAGER'
                    &&
                    $instance->subject_type
                    ===
                    InventoryRequest::class
                    &&
                    $instance->subject_id !== null
                ) {

                    $inventoryRequest =
                        InventoryRequest::withoutGlobalScopes()
                            ->with('items')
                            ->lockForUpdate()
                            ->findOrFail(
                                $instance->subject_id
                            );


                    if (
                        (int) $inventoryRequest->company_id
                        !==
                        (int) $instance->company_id
                    ) {

                        throw ValidationException::withMessages([
                            'request' =>
                                'درخواست کالا متعلق به شرکت این گردش کاری نیست.',
                        ]);
                    }


                    $submittedItems =
                        $request->input(
                            'items',
                            []
                        );


                    $positiveApprovedItems =
                        0;


                    foreach (
                        $inventoryRequest->items
                        as $item
                    ) {

                        $submitted =
                            $submittedItems[
                                $item->id
                            ]
                            ?? null;


                        if (
                            $submitted === null
                            ||
                            !array_key_exists(
                                'approved_quantity',
                                $submitted
                            )
                        ) {

                            throw ValidationException::withMessages([
                                'items' =>
                                    'تعداد تأییدشده تمام اقلام باید مشخص شود.',
                            ]);
                        }


                        $approvedQuantity =
                            (float) $submitted[
                                'approved_quantity'
                            ];


                        $requestedQuantity =
                            (float) $item
                                ->requested_quantity;


                        if (
                            $approvedQuantity < 0
                            ||
                            $approvedQuantity
                            >
                            $requestedQuantity
                        ) {

                            throw ValidationException::withMessages([
                                'items.' .
                                $item->id .
                                '.approved_quantity' =>
                                    'تعداد تأییدشده «' .
                                    $item->item_name .
                                    '» باید بین صفر و تعداد درخواستی باشد.',
                            ]);
                        }


                        if (
                            $approvedQuantity > 0
                        ) {

                            $positiveApprovedItems++;
                        }


                        $item->update([
                            'approved_quantity' =>
                                $approvedQuantity,

                            'status' =>
                                $approvedQuantity > 0
                                    ? 'approved'
                                    : 'rejected',

                            'decision_note' =>
                                isset(
                                    $submitted[
                                        'decision_note'
                                    ]
                                )
                                    ? trim(
                                        (string) $submitted[
                                            'decision_note'
                                        ]
                                    )
                                    : null,
                        ]);
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | At least one approved item
                    |--------------------------------------------------------------------------
                    */

                    if (
                        $positiveApprovedItems
                        ===
                        0
                    ) {

                        throw ValidationException::withMessages([
                            'items' =>
                                'حداقل یک قلم باید دارای تعداد تأییدشده بیشتر از صفر باشد. در غیر این صورت کل درخواست را رد کنید.',
                        ]);
                    }
                }


                /*
                |--------------------------------------------------------------------------
                | Approve
                |--------------------------------------------------------------------------
                */

                if (
                    $action === 'approve'
                ) {

                    $result =
                        $runtimeService->approve(
                            instance:
                                $instance,

                            actorEmployee:
                                $employee,

                            actorUser:
                                $user,

                            comment:
                                $comment,

                            transitionKey:
                                $transitionKey
                        );


                    $signedOnly =
                        $step->approval_mode
                        ===
                        WorkflowStepClaimService::MODE_ROLE_ALL
                        &&
                        $result->status === 'pending'
                        &&
                        (int) $result->current_step_id
                        ===
                        (int) $step->id;


                    return redirect()
                        ->route(
                            'approvals.index'
                        )
                        ->with(
                            'success',
                            $signedOnly
                                ? 'امضای شما ثبت شد؛ این مرحله تا تأیید سایر اعضای نقش باز می‌ماند.'
                                : 'مرحله با موفقیت تأیید شد.'
                        );
                }


                /*
                |--------------------------------------------------------------------------
                | Reject
                |--------------------------------------------------------------------------
                */

                $runtimeService->reject(
                    instance:
                        $instance,

                    actorEmployee:
                        $employee,

                    actorUser:
                        $user,

                    comment:
                        $comment,

                    rejectionAction:
                        $rejectionAction,

                    returnStepId:
                        $returnStepId
                );


                return redirect()
                    ->route(
                        'approvals.index'
                    )
                    ->with(
                        'success',
                        'مرحله رد شد.'
                    );
            }
        );
    }


    public function saveWarehouseAllocations(
        WarehouseAllocationRequest $request,
        WorkflowInstanceStep $step,
        InventoryAssetAllocationService $allocationService
    ): RedirectResponse {

        $user =
            $request->user();


        $employee =
            $this->resolveEmployee(
                $user
            );


        $this->ensureCanAct(
            $user,
            $employee,
            $step
        );


        if (
            $step->code
            !==
            'WAREHOUSE'
        ) {

            abort(404);
        }


        $step->loadMissing(
            'instance'
        );


        $instance =
            $step->instance;


        if (
            $instance->subject_type
            !==
            InventoryRequest::class
            ||
            $instance->subject_id === null
        ) {

            throw ValidationException::withMessages([
                'request' =>
                    'موضوع این مرحله یک درخواست کالا نیست.',
            ]);
        }


        return DB::transaction(
            function () use (
                $request,
                $instance,
                $user,
                $allocationService
            ): RedirectResponse {

                $inventoryRequest =
                    InventoryRequest::withoutGlobalScopes()
                        ->with('items')
                        ->lockForUpdate()
                        ->findOrFail(
                            $instance->subject_id
                        );


                if (
                    (int) $inventoryRequest->company_id
                    !==
                    (int) $instance->company_id
                ) {

                    throw ValidationException::withMessages([
                        'request' =>
                            'شرکت درخواست و گردش کاری مطابقت ندارد.',
                    ]);
                }


                $submitted =
                    $request->input(
                        'allocations',
                        []
                    );


                $validItemIds =
                    $inventoryRequest->items
                        ->pluck('id')
                        ->map(
                            fn ($id) =>
                                (int) $id
                        )
                        ->all();


                /*
                |--------------------------------------------------------------------------
                | Reject foreign item IDs
                |--------------------------------------------------------------------------
                */

                foreach (
                    array_keys($submitted)
                    as $submittedItemId
                ) {

                    if (
                        !in_array(
                            (int) $submittedItemId,
                            $validItemIds,
                            true
                        )
                    ) {

                        throw ValidationException::withMessages([
                            'allocations' =>
                                'یکی از اقلام ارسالی متعلق به این درخواست نیست.',
                        ]);
                    }
                }


                /*
                |--------------------------------------------------------------------------
                | Build desired pairs
                |--------------------------------------------------------------------------
                */

                $desiredPairs =
                    [];


                $allSelectedAssetIds =
                    [];


                foreach (
                    $inventoryRequest->items
                    as $item
                ) {

                    $selectedIds =
                        collect(
                            $submitted[
                                $item->id
                            ]
                            ?? []
                        )
                            ->map(
                                fn ($id) =>
                                    (int) $id
                            )
                            ->unique()
                            ->values();


                    /*
                    |--------------------------------------------------------------------------
                    | Asset quantities are discrete
                    |--------------------------------------------------------------------------
                    */

                    $approvedQuantity =
                        (float) (
                            $item->approved_quantity
                            ??
                            0
                        );


                    if (
                        abs(
                            $approvedQuantity
                            -
                            round($approvedQuantity)
                        )
                        >
                        0.000001
                    ) {

                        throw ValidationException::withMessages([
                            'allocations.' . $item->id =>
                                'برای اموال، تعداد تأییدشده باید عدد صحیح باشد.',
                        ]);
                    }


                    if (
                        $selectedIds->count()
                        >
                        (int) round(
                            $approvedQuantity
                        )
                    ) {

                        throw ValidationException::withMessages([
                            'allocations.' . $item->id =>
                                'تعداد اموال انتخاب‌شده برای «' .
                                $item->item_name .
                                '» بیشتر از تعداد تأییدشده است.',
                        ]);
                    }


                    foreach (
                        $selectedIds
                        as $assetId
                    ) {

                        if (
                            in_array(
                                $assetId,
                                $allSelectedAssetIds,
                                true
                            )
                        ) {

                            throw ValidationException::withMessages([
                                'allocations' =>
                                    'یک دارایی نمی‌تواند همزمان برای دو قلم انتخاب شود.',
                            ]);
                        }


                        $allSelectedAssetIds[] =
                            $assetId;


                        $desiredPairs[
                            $item->id . ':' . $assetId
                        ] = [
                            'item' =>
                                $item,

                            'asset_id' =>
                                $assetId,
                        ];
                    }
                }


                /*
                |--------------------------------------------------------------------------
                | Existing active allocations
                |--------------------------------------------------------------------------
                */

                $existing =
                    InventoryRequestAllocation::query()
                        ->where(
                            'inventory_request_id',
                            $inventoryRequest->id
                        )
                        ->whereIn(
                            'status',
                            [
                                'reserved',
                                'approved',
                            ]
                        )
                        ->lockForUpdate()
                        ->get();


                /*
                |--------------------------------------------------------------------------
                | Release removed selections first
                |--------------------------------------------------------------------------
                */

                foreach (
                    $existing
                    as $allocation
                ) {

                    $pairKey =
                        $allocation->inventory_request_item_id
                        . ':'
                        . $allocation->asset_id;


                    if (
                        !array_key_exists(
                            $pairKey,
                            $desiredPairs
                        )
                    ) {

                        $allocationService->release(
                            $allocation
                        );
                    }
                }


                /*
                |--------------------------------------------------------------------------
                | Refresh currently active pairs
                |--------------------------------------------------------------------------
                */

                $activePairs =
                    InventoryRequestAllocation::query()
                        ->where(
                            'inventory_request_id',
                            $inventoryRequest->id
                        )
                        ->whereIn(
                            'status',
                            [
                                'reserved',
                                'approved',
                            ]
                        )
                        ->get()
                        ->mapWithKeys(
                            fn ($allocation) => [
                                $allocation->inventory_request_item_id
                                . ':'
                                . $allocation->asset_id
                                =>
                                true,
                            ]
                        );


                /*
                |--------------------------------------------------------------------------
                | Reserve new selections
                |--------------------------------------------------------------------------
                */

                foreach (
                    $desiredPairs
                    as $pairKey => $desired
                ) {

                    if (
                        $activePairs->has(
                            $pairKey
                        )
                    ) {
                        continue;
                    }


                    $asset =
                        \App\Models\Asset::withoutGlobalScopes()
                            ->findOrFail(
                                $desired[
                                    'asset_id'
                                ]
                            );


                    $allocationService->reserve(
                        request:
                            $inventoryRequest,

                        item:
                            $desired[
                                'item'
                            ],

                        asset:
                            $asset,

                        actor:
                            $user
                    );
                }


                return back()->with(
                    'success',
                    'انتخاب و رزرو اموال با موفقیت ذخیره شد.'
                );
            }
        );
    }

    /**
     * بارگذاری موضوع گردش کار با بررسی مرز شرکت.
     *
     * هر سه موضوع (درخواست کالا، جابه‌جایی، تعمیر) از یک مسیر واحد خوانده
     * می‌شوند تا بررسی شرکت و پاسخ ۴۰۴ تنها یک‌جا پیاده‌سازی شود.
     */
    private function findSubject(
        WorkflowInstance $instance,
        string $modelClass,
        array $relations
    ): ?Model {

        if (
            $instance->subject_type !== $modelClass
            ||
            $instance->subject_id === null
        ) {
            return null;
        }


        $subject =
            $modelClass::withoutGlobalScopes()
                ->with($relations)
                ->findOrFail(
                    $instance->subject_id
                );


        if (
            (int) $subject->company_id
            !==
            (int) $instance->company_id
        ) {
            abort(404);
        }


        return $subject;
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


    private function ensureCanAct(
        User $user,
        ?Employee $employee,
        WorkflowInstanceStep $step
    ): void {

        if (
            ! $user->hasPermission(
                WorkflowStepClaimService::APPROVAL_PERMISSION
            )
        ) {
            abort(
                403,
                'برای اقدام روی تأییدها به مجوز تأیید (approvals.act) نیاز است.'
            );
        }


        $step->loadMissing(
            'instance'
        );


        if (
            $step->status
            !==
            'pending'
        ) {
            abort(404);
        }


        if (
            !$user->isSuperAdmin()
            &&
            (int) $step->instance->company_id
            !==
            (int) $user->company_id
        ) {
            abort(404);
        }


        $userMatches =
            $step->resolved_user_id !== null
            &&
            (int) $step->resolved_user_id
            ===
            (int) $user->id;


        $employeeMatches =
            $employee !== null
            &&
            $step->resolved_employee_id !== null
            &&
            (int) $step->resolved_employee_id
            ===
            (int) $employee->id;


        $roleMatches =
            $user->role_id !== null
            &&
            $step->resolved_role_id !== null
            &&
            in_array(
                $step->approval_mode,
                [
                    WorkflowStepClaimService::MODE_ROLE_QUEUE,
                    WorkflowStepClaimService::MODE_ROLE_ALL,
                ],
                true
            )
            &&
            (int) $user->role_id
            ===
            (int) $step->resolved_role_id;


        if (
            $roleMatches
            &&
            $step->approval_mode === WorkflowStepClaimService::MODE_ROLE_QUEUE
            &&
            $step->claimed_by_user_id !== null
            &&
            (int) $step->claimed_by_user_id !== (int) $user->id
        ) {
            abort(404);
        }


        if (
            $roleMatches
            &&
            $step->approval_mode === WorkflowStepClaimService::MODE_ROLE_ALL
            &&
            $step->claims()
                ->where('user_id', $user->id)
                ->whereNull('released_at')
                ->exists()
        ) {
            abort(404);
        }


        if (
            !$userMatches
            &&
            !$employeeMatches
            &&
            !$roleMatches
        ) {
            abort(404);
        }
    }

    public function finalizeWarehouseSelection(
        \Illuminate\Http\Request $request,
        WorkflowInstanceStep $step,
        WarehouseSpecialistGateService $gateService
    ): RedirectResponse {

        $user =
            $request->user();


        $employee =
            $this->resolveEmployee(
                $user
            );


        $this->ensureCanAct(
            $user,
            $employee,
            $step
        );


        if (
            $step->code
            !==
            'WAREHOUSE'
        ) {

            abort(404);
        }


        $step->loadMissing(
            'instance'
        );


        $instance =
            $step->instance;


        if (
            $instance->subject_type
            !==
            InventoryRequest::class
            ||
            $instance->subject_id === null
        ) {

            throw ValidationException::withMessages([
                'request' =>
                    'موضوع این مرحله یک درخواست کالا نیست.',
            ]);
        }


        $inventoryRequest =
            InventoryRequest::withoutGlobalScopes()
                ->with('items')
                ->findOrFail(
                    $instance->subject_id
                );


        $result =
            $gateService->finalizeWarehouse(
                instance:
                    $instance,

                inventoryRequest:
                    $inventoryRequest,

                warehouseStep:
                    $step,

                actorEmployee:
                    $employee,

                actorUser:
                    $user,

                comment:
                    $request->filled('comment')
                        ? trim(
                            (string) $request->input(
                                'comment'
                            )
                        )
                        : null
            );


        if (
            $result['branch_count']
            >
            0
        ) {

            return redirect()
                ->route(
                    'approvals.index'
                )
                ->with(
                    'success',
                    'انتخاب اموال نهایی شد و '
                    .
                    $result['branch_count']
                    .
                    ' مسیر تأیید تخصصی به‌صورت موازی فعال شد.'
                );
        }


        return redirect()
            ->route(
                'approvals.index'
            )
            ->with(
                'success',
                'انتخاب اموال نهایی شد و درخواست به مرحله بعد منتقل شد.'
            );
    }

}