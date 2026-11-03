<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetRepairRequest;
use App\Models\Employee;
use App\Models\User;
use App\Models\Workflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AssetRepairRequestService
{
    public function __construct(
        private readonly WorkflowRuntimeService $workflowRuntimeService,
        private readonly AuditLogService $auditLogService,
        private readonly AssetOperationConflictService $operationConflicts
    ) {}

    public function createDraft(
        Asset $asset,
        User $requesterUser,
        ?Employee $requesterEmployee,
        string $title,
        string $problemDescription,
        string $priority = AssetRepairRequest::PRIORITY_NORMAL,
        int|float|string|null $estimatedCost = null
    ): AssetRepairRequest {
        $this->validateRequester($asset, $requesterUser, $requesterEmployee);
        $this->validateAsset($asset);
        $this->validatePriority($priority);
        $this->ensureNoOpenRepair($asset);
        $this->operationConflicts->assertCanStartRepair($asset);

        return DB::transaction(function () use (
            $asset,
            $requesterUser,
            $requesterEmployee,
            $title,
            $problemDescription,
            $priority,
            $estimatedCost
        ): AssetRepairRequest {
            $lockedAsset = Asset::withoutGlobalScopes()
                ->whereKey($asset->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->validateRequester($lockedAsset, $requesterUser, $requesterEmployee);
            $this->validateAsset($lockedAsset);
            $this->ensureNoOpenRepair($lockedAsset);
            $this->operationConflicts->assertCanStartRepair($lockedAsset);

            $repair = AssetRepairRequest::withoutGlobalScopes()->create([
                'company_id' => $lockedAsset->company_id,
                'asset_id' => $lockedAsset->id,
                'requested_by_user_id' => $requesterUser->id,
                'requested_by_employee_id' => $requesterEmployee?->id,
                'status' => AssetRepairRequest::STATUS_DRAFT,
                'priority' => $priority,
                'title' => trim($title),
                'problem_description' => trim($problemDescription),
                'estimated_cost' => $estimatedCost,
                'reported_at' => now(),
            ]);

            $this->auditLogService->log(
                action: 'asset_repair.created',
                subject: $repair,
                newValues: [
                    'status' => $repair->status,
                    'asset_id' => $repair->asset_id,
                    'priority' => $repair->priority,
                    'estimated_cost' => $repair->estimated_cost,
                ],
                description: 'Asset repair request created.',
                actor: $requesterUser
            );

            return $repair;
        });
    }

    public function submit(AssetRepairRequest $repairRequest): AssetRepairRequest
    {
        return DB::transaction(function () use ($repairRequest): AssetRepairRequest {
            $locked = AssetRepairRequest::withoutGlobalScopes()
                ->whereKey($repairRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== AssetRepairRequest::STATUS_DRAFT) {
                throw ValidationException::withMessages([
                    'repair_request' => 'فقط درخواست تعمیر در وضعیت پیش‌نویس قابل ارسال است. صفحه را به‌روزرسانی کنید؛ اگر وضعیت درخواست نامشخص است با مسئول سامانه تماس بگیرید.',
                ]);
            }

            if ($locked->workflow_instance_id !== null) {
                throw ValidationException::withMessages([
                    'workflow' => 'برای این درخواست قبلاً گردش‌کار ایجاد شده است. از ثبت یا ارسال دوباره خودداری کنید و وضعیت را در کارهای من بررسی کنید.',
                ]);
            }

            $asset = Asset::withoutGlobalScopes()
                ->whereKey($locked->asset_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $asset->company_id !== (int) $locked->company_id) {
                throw ValidationException::withMessages([
                    'asset' => 'شرکت دارایی با شرکت درخواست تعمیر یکسان نیست. این مورد نیاز به بررسی مسئول سامانه دارد.',
                ]);
            }

            $this->validateAsset($asset);

            $requesterUser = User::withoutGlobalScopes()
                ->findOrFail($locked->requested_by_user_id);

            $requesterEmployee = $locked->requested_by_employee_id !== null
                ? Employee::withoutGlobalScopes()->findOrFail($locked->requested_by_employee_id)
                : null;

            $this->validateRequester($asset, $requesterUser, $requesterEmployee);

            $workflow = Workflow::withoutGlobalScopes()
                ->where('company_id', $locked->company_id)
                ->where('process_type', 'asset_repair')
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderByDesc('version')
                ->orderByDesc('id')
                ->first();

            if ($workflow === null) {
                throw ValidationException::withMessages([
                    'workflow' => 'گردش‌کار فعال «تعمیر و نگهداری اموال» برای شرکت تنظیم نشده است. با مدیر سامانه شرکت تماس بگیرید تا از بخش مدیریت ← گردش‌کارها آن را فعال یا تنظیم کند.',
                ]);
            }

            $instance = $this->workflowRuntimeService->start(
                workflow: $workflow,
                requesterEmployee: $requesterEmployee,
                requesterUser: $requesterUser,
                subjectType: AssetRepairRequest::class,
                subjectId: $locked->id,
                context: [
                    'asset_id' => $asset->id,
                    'priority' => $locked->priority,
                    'title' => $locked->title,
                    'estimated_cost' => $locked->estimated_cost,
                ]
            );

            $locked->update([
                'workflow_instance_id' => $instance->id,
                'status' => AssetRepairRequest::STATUS_SUBMITTED,
                'submitted_at' => now(),
            ]);

            $this->auditLogService->log(
                action: 'asset_repair.submitted',
                subject: $locked,
                oldValues: [
                    'status' => AssetRepairRequest::STATUS_DRAFT,
                    'workflow_instance_id' => null,
                ],
                newValues: [
                    'status' => $locked->status,
                    'workflow_instance_id' => $locked->workflow_instance_id,
                    'submitted_at' => $locked->submitted_at,
                ],
                description: 'Asset repair request submitted for approval.',
                actor: $requesterUser
            );

            return $locked->fresh([
                'asset',
                'requesterUser',
                'requesterEmployee',
                'workflowInstance',
            ]);
        });
    }

    private function validateRequester(
        Asset $asset,
        User $requesterUser,
        ?Employee $requesterEmployee
    ): void {
        if (
            ! $requesterUser->isSuperAdmin()
            && (int) $requesterUser->company_id !== (int) $asset->company_id
        ) {
            throw ValidationException::withMessages([
                    'requester' => 'ثبت‌کننده درخواست متعلق به شرکت این دارایی نیست. با مدیر سامانه شرکت تماس بگیرید.',
            ]);
        }

        if (
            $requesterEmployee !== null
            && (int) $requesterEmployee->company_id !== (int) $asset->company_id
        ) {
            throw ValidationException::withMessages([
                    'requester_employee' => 'پرسنل ثبت‌کننده به شرکت این دارایی تعلق ندارد. با مدیر سامانه شرکت تماس بگیرید.',
            ]);
        }

        if (
            $requesterEmployee !== null
            && $requesterEmployee->user_id !== null
            && (int) $requesterEmployee->user_id !== (int) $requesterUser->id
        ) {
            throw ValidationException::withMessages([
                    'requester_employee' => 'حساب کاربری شما به رکورد پرسنلی صحیح متصل نیست. با مدیر سامانه شرکت تماس بگیرید.',
            ]);
        }
    }

    private function validateAsset(Asset $asset): void
    {
        if (! $asset->is_active || $asset->status === 'destroyed') {
            throw ValidationException::withMessages([
                    'asset' => 'دارایی غیرفعال یا اسقاط‌شده قابل ورود به فرایند تعمیر نیست. ابتدا وضعیت دارایی را با مسئول اموال بررسی کنید.',
            ]);
        }
    }

    private function validatePriority(string $priority): void
    {
        if (! in_array($priority, [
            AssetRepairRequest::PRIORITY_LOW,
            AssetRepairRequest::PRIORITY_NORMAL,
            AssetRepairRequest::PRIORITY_HIGH,
            AssetRepairRequest::PRIORITY_CRITICAL,
        ], true)) {
            throw ValidationException::withMessages([
                    'priority' => 'اولویت انتخاب‌شده برای تعمیر معتبر نیست. فرم را دوباره بررسی و ارسال کنید.',
            ]);
        }
    }

    private function ensureNoOpenRepair(Asset $asset): void
    {
        $exists = AssetRepairRequest::withoutGlobalScopes()
            ->where('company_id', $asset->company_id)
            ->where('asset_id', $asset->id)
            ->whereIn('status', [
                AssetRepairRequest::STATUS_DRAFT,
                AssetRepairRequest::STATUS_SUBMITTED,
                AssetRepairRequest::STATUS_IN_REVIEW,
                AssetRepairRequest::STATUS_APPROVED,
                AssetRepairRequest::STATUS_IN_REPAIR,
            ])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                    'asset' => 'برای این دارایی یک درخواست تعمیر باز وجود دارد. برای جلوگیری از ثبت تکراری، همان درخواست را پیگیری کنید.',
            ]);
        }
    }
}
