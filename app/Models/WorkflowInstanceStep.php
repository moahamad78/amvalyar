<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\WorkflowStepClaimService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class WorkflowInstanceStep extends Model
{
    protected $fillable = [

        'workflow_instance_id',
        'workflow_step_id',

        'name',
        'code',
        'step_type',
        'approver_type',
        'approver_reference_id',
        'sort_order',
        'is_required',
        'rejection_action',
        'due_hours',
        'conditions',
        'settings',

        'resolved_employee_id',
        'resolved_user_id',
        'resolved_role_id',

        'approval_mode',
        'claimed_by_user_id',
        'claimed_at',
        'outcome_key',

        'status',

        'activated_at',
        'due_at',
        'reminded_at',
        'escalated_at',
        'acted_at',

        'acted_by_employee_id',
        'acted_by_user_id',

        'comment',
    ];


    protected $casts = [

        'sort_order' =>
            'integer',

        'is_required' =>
            'boolean',

        'due_hours' =>
            'integer',

        'conditions' =>
            'array',

        'settings' =>
            'array',

        'activated_at' =>
            'datetime',

        'due_at' =>
            'datetime',

        'reminded_at' =>
            'datetime',

        'escalated_at' =>
            'datetime',

        'acted_at' =>
            'datetime',

        'claimed_at' =>
            'datetime',
    ];


    public function instance(): BelongsTo
    {
        return $this->belongsTo(
            WorkflowInstance::class,
            'workflow_instance_id'
        );
    }


    public function actions(): HasMany
    {
        return $this->hasMany(
            WorkflowStepAction::class,
            'workflow_instance_step_id'
        )
        ->orderBy('acted_at')
        ->orderBy('id');
    }

    public function workflowStep(): BelongsTo
    {
        return $this->belongsTo(
            WorkflowStep::class
        );
    }


    public function resolvedEmployee(): BelongsTo
    {
        return $this->belongsTo(
            Employee::class,
            'resolved_employee_id'
        );
    }


    public function resolvedUser(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'resolved_user_id'
        );
    }


    public function actedByEmployee(): BelongsTo
    {
        return $this->belongsTo(
            Employee::class,
            'acted_by_employee_id'
        );
    }


    public function actedByUser(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'acted_by_user_id'
        );
    }


    public function resolvedRole(): BelongsTo
    {
        return $this->belongsTo(
            Role::class,
            'resolved_role_id'
        );
    }


    public function claimedByUser(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'claimed_by_user_id'
        );
    }


    public function claims(): HasMany
    {
        return $this->hasMany(
            WorkflowStepClaim::class,
            'workflow_instance_step_id'
        );
    }


    /**
     * مراحل قابل مشاهده و اقدام برای کاربر: تخصیص مستقیم به کاربر یا
     * کارمند، یا صف نقش. کاربر بدون مجوز approvals.act هیچ مرحله‌ای نمی‌بیند.
     */
    public function scopeApprovalVisibleTo(
        Builder $query,
        User $user,
        ?Employee $employee
    ): Builder {

        if (
            ! $user->hasPermission(
                WorkflowStepClaimService::APPROVAL_PERMISSION
            )
        ) {
            return $query->whereRaw('1 = 0');
        }


        return $query->where(
            function (Builder $assigned) use ($user, $employee): void {

                $assigned->where(
                    'resolved_user_id',
                    $user->id
                );

                if ($employee !== null) {

                    $assigned->orWhere(
                        'resolved_employee_id',
                        $employee->id
                    );
                }

                if ($user->role_id !== null) {

                    $assigned->orWhere(
                        fn (Builder $roleQueue) =>
                            $roleQueue->pendingForRoleQueue($user)
                    );
                }
            }
        );
    }


    /**
     * مراحلی که کاربر به‌خاطر نقشش می‌تواند ببیند:
     * صف نقشِ برنداشته‌شده یا برداشته‌شده توسط خودش،
     * و امضای چندگانه‌ای که او هنوز امضا نکرده است.
     */
    public function scopePendingForRoleQueue(
        Builder $query,
        User $user
    ): Builder {

        if ($user->role_id === null) {
            return $query->whereRaw('1 = 0');
        }


        return $query->where(
            function (Builder $roleQuery) use ($user): void {

                $roleQuery
                    ->where(
                        'resolved_role_id',
                        $user->role_id
                    )
                    ->where(
                        function (Builder $mode) use ($user): void {

                            $mode
                                ->where(
                                    function (Builder $queue) use ($user): void {

                                        $queue
                                            ->where(
                                                'approval_mode',
                                                'role_queue'
                                            )
                                            ->where(
                                                function (Builder $claim) use ($user): void {

                                                    $claim
                                                        ->whereNull(
                                                            'claimed_by_user_id'
                                                        )
                                                        ->orWhere(
                                                            'claimed_by_user_id',
                                                            $user->id
                                                        );
                                                }
                                            );
                                    }
                                )
                                ->orWhere(
                                    function (Builder $all) use ($user): void {

                                        $all
                                            ->where(
                                                'approval_mode',
                                                'role_all'
                                            )
                                            ->whereDoesntHave(
                                                'claims',
                                                fn (Builder $signature) => $signature
                                                    ->where(
                                                        'user_id',
                                                        $user->id
                                                    )
                                                    ->whereNull(
                                                        'released_at'
                                                    )
                                            );
                                    }
                                );
                        }
                    );
            }
        );
    }
}