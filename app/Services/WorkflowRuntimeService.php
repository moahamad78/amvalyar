<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowInstance;
use App\Models\WorkflowInstanceStep;
use App\Models\WorkflowStep;
use App\Models\WorkflowStepAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WorkflowRuntimeService
{
    /**
     * رفتارهایی که مرحله می‌تواند هنگام رد داشته باشد. ترتیب همان ترتیب
     * نمایش در فرم است؛ اولین انتخاب، رفتار پیش‌فرض آن مرحله می‌شود.
     */
    public const REJECTION_LABELS = [
        'terminate' => 'پایان فرآیند',
        'return_previous' => 'بازگشت به مرحلهٔ قبل',
        'return_first' => 'بازگشت به مرحلهٔ اول',
        'return_choose' => 'انتخاب مرحله',
        'return_requester' => 'بازگشت به درخواست‌کننده',
    ];


    public function __construct(
        private readonly WorkflowApproverResolver $approverResolver,
        private readonly AssetMovementFinalizer $assetMovementFinalizer,
        private readonly AssetRepairWorkflowFinalizer $assetRepairWorkflowFinalizer,
        private readonly InventoryRequestWorkflowFinalizer $inventoryRequestWorkflowFinalizer,
        private readonly WorkflowStepClaimService $stepClaimService,
        private readonly WorkflowInstanceGraphService $instanceGraphService,
        private readonly WorkflowConditionEvaluator $conditionEvaluator
    ) {
    }


    public function start(
        Workflow $workflow,
        ?Employee $requesterEmployee = null,
        ?User $requesterUser = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        array $context = []
    ): WorkflowInstance {

        if (!$workflow->is_active) {

            throw ValidationException::withMessages([
                'workflow' =>
                    'گردش کاری انتخاب‌شده غیرفعال است.',
            ]);
        }


        $steps =
            $workflow->activeSteps()
                ->get();


        if ($steps->isEmpty()) {

            throw ValidationException::withMessages([
                'workflow' =>
                    'گردش کاری هیچ مرحله فعالی ندارد.',
            ]);
        }


        if (
            $requesterEmployee !== null
            &&
            (int) $requesterEmployee->company_id
            !==
            (int) $workflow->company_id
        ) {

            throw ValidationException::withMessages([
                'requester_employee_id' =>
                    'پرسنل درخواست‌کننده متعلق به شرکت گردش کاری نیست.',
            ]);
        }


        if (
            $requesterUser !== null
            &&
            !$requesterUser->isSuperAdmin()
            &&
            (int) $requesterUser->company_id
            !==
            (int) $workflow->company_id
        ) {

            throw ValidationException::withMessages([
                'requester_user_id' =>
                    'کاربر درخواست‌کننده متعلق به شرکت گردش کاری نیست.',
            ]);
        }


        return DB::transaction(
            function () use (
                $workflow,
                $steps,
                $requesterEmployee,
                $requesterUser,
                $subjectType,
                $subjectId,
                $context
            ): WorkflowInstance {

                $instance =
                    WorkflowInstance::withoutGlobalScopes()
                        ->create([
                            'company_id' =>
                                $workflow->company_id,

                            'workflow_id' =>
                                $workflow->id,

                            'workflow_name' =>
                                $workflow->name,

                            'workflow_code' =>
                                $workflow->code,

                            'process_type' =>
                                $workflow->process_type,

                            'workflow_version' =>
                                $workflow->version,

                            'subject_type' =>
                                $subjectType,

                            'subject_id' =>
                                $subjectId,

                            'requester_employee_id' =>
                                $requesterEmployee?->id,

                            'requester_user_id' =>
                                $requesterUser?->id,

                            'status' =>
                                'pending',

                            'started_at' =>
                                now(),

                            'context' =>
                                $context,
                        ]);


                foreach ($steps as $step) {

                    WorkflowInstanceStep::query()
                        ->create([
                            'workflow_instance_id' =>
                                $instance->id,

                            'workflow_step_id' =>
                                $step->id,

                            'name' =>
                                $step->name,

                            'code' =>
                                $step->code,

                            'step_type' =>
                                $step->step_type,

                            'approver_type' =>
                                $step->approver_type,

                            'approver_reference_id' =>
                                $step->approver_reference_id,

                            'approval_mode' =>
                                $this->approvalModeFor($step),

                            'sort_order' =>
                                $step->sort_order,

                            'is_required' =>
                                $step->is_required,

                            'rejection_action' =>
                                $step->rejection_action,

                            'due_hours' =>
                                $step->due_hours,

                            'conditions' =>
                                $step->conditions,

                            'settings' =>
                                $step->settings,

                            'status' =>
                                'waiting',
                        ]);
                }


                $instance =
                    $instance->fresh([
                        'steps',
                        'requesterEmployee',
                        'requesterUser',
                    ]);


                if ($instance === null) {

                    throw ValidationException::withMessages([
                        'workflow' =>
                            'نمونه گردش کاری پس از ایجاد قابل بازیابی نیست.',
                    ]);
                }


                $firstStep =
                    $this->instanceGraphService
                        ->snapshot(
                            $instance
                        )
                    ?? $instance->steps
                        ->first();


                if ($firstStep === null) {

                    throw ValidationException::withMessages([
                        'workflow' =>
                            'مرحله اول گردش کاری قابل تشخیص نیست.',
                    ]);
                }


                $this->activateStep(
                    $instance,
                    $firstStep
                );


                $instance->update([
                    'current_step_id' =>
                        $firstStep->id,
                ]);


                return $this->progressAutomatedSteps(
                    $instance
                )->fresh([
                    'steps',
                    'currentStep',
                    'requesterEmployee',
                    'requesterUser',
                ]);
            }
        );
    }


    public function activateStep(
        WorkflowInstance $instance,
        WorkflowInstanceStep $step
    ): WorkflowInstanceStep {

        if (
            (int) $step->workflow_instance_id
            !==
            (int) $instance->id
        ) {

            throw ValidationException::withMessages([
                'step' =>
                    'مرحله انتخاب‌شده متعلق به این نمونه گردش کاری نیست.',
            ]);
        }


        if (
            !in_array(
                $step->status,
                [
                    'waiting',
                    'pending',
                ],
                true
            )
        ) {

            throw ValidationException::withMessages([
                'step' =>
                    'مرحله در وضعیت قابل فعال‌سازی نیست.',
            ]);
        }


        /*
         * مرحله‌ای که دوباره فعال می‌شود دور تازه‌ای از تأیید است؛ قفل و
         * امضاهای دور قبلی نباید به این دور منتقل شوند.
         */

        $this->stepClaimService->release(
            $step
        );


        $resolved =
            $this->approverResolver->resolve(
                $instance,
                $step
            );


        $employee =
            $resolved['employee']
            ?? null;

        $user =
            $resolved['user']
            ?? null;

        $roleId =
            $resolved['role_id']
            ?? null;


        if (
            $step->approver_type !== null
            &&
            $step->approver_type !== 'system'
            &&
            $employee === null
            &&
            $user === null
            &&
            $roleId === null
        ) {

            throw ValidationException::withMessages([
                'approver' =>
                    'تأییدکننده واقعی این مرحله قابل تشخیص نیست.',
            ]);
        }


        $step->update([
            'resolved_employee_id' =>
                $employee?->id,

            'resolved_user_id' =>
                $user?->id,

            'resolved_role_id' =>
                $roleId,

            'outcome_key' =>
                null,

            'status' =>
                'pending',

            'reminded_at' =>
                null,

            'escalated_at' =>
                null,

            'activated_at' =>
                now(),

            'due_at' =>
                $step->due_hours
                    ? now()->addHours(
                        $step->due_hours
                    )
                    : null,
        ]);


        return $step->fresh([
            'resolvedEmployee',
            'resolvedUser',
        ]);
    }


    public function approve(
        WorkflowInstance $instance,
        ?Employee $actorEmployee = null,
        ?User $actorUser = null,
        ?string $comment = null,
        ?string $transitionKey = null
    ): WorkflowInstance {

        return DB::transaction(
            function () use (
                $instance,
                $actorEmployee,
                $actorUser,
                $comment,
                $transitionKey
            ): WorkflowInstance {

                $instance =
                    WorkflowInstance::withoutGlobalScopes()
                        ->lockForUpdate()
                        ->findOrFail(
                            $instance->id
                        );


                $this->ensureInstancePending(
                    $instance
                );


                $step =
                    $this->getLockedCurrentStep(
                        $instance
                    );


                $this->ensureActorCanAct(
                    $instance,
                    $step,
                    $actorEmployee,
                    $actorUser
                );


                /*
                 * در مرحلهٔ «همهٔ نقش» امضای میانی مرحله را جلو نمی‌برد؛
                 * پس شاخهٔ انتخاب‌شده باید پیش از ثبت امضا روی مرحله بماند.
                 */

                $transitionKey =
                    $this->rememberRoleAllBranch(
                        $instance,
                        $step,
                        $transitionKey
                    );


                if (
                    $this->registerRoleQueueParticipation(
                        $instance,
                        $step,
                        $actorEmployee,
                        $actorUser
                    )
                ) {

                    return $instance->fresh([
                        'steps',
                        'currentStep',
                    ]);
                }


                $fromStatus =
                    $step->status;


                $step->update([
                    'status' =>
                        'approved',

                    'acted_at' =>
                        now(),

                    'acted_by_employee_id' =>
                        $actorEmployee?->id,

                    'acted_by_user_id' =>
                        $actorUser?->id,

                    'comment' =>
                        $comment,
                ]);


                $this->recordAction(
                    instance:
                        $instance,

                    step:
                        $step,

                    action:
                        'approve',

                    fromStatus:
                        $fromStatus,

                    toStatus:
                        'approved',

                    actorEmployee:
                        $actorEmployee,

                    actorUser:
                        $actorUser,

                    comment:
                        $comment
                );


                $nextStep =
                    $this->nextStepAfter(
                        $instance,
                        $step,
                        $transitionKey
                    );


                $this->skipUnreachableSteps(
                    $instance,
                    $nextStep
                );


                if ($nextStep === null) {

                    $instance->update([
                        'status' =>
                            'completed',

                        'current_step_id' =>
                            null,

                        'completed_at' =>
                            now(),
                    ]);


                    $this->recordAction(
                        instance:
                            $instance,

                        step:
                            $step,

                        action:
                            'complete',

                        fromStatus:
                            'pending',

                        toStatus:
                            'completed',

                        actorEmployee:
                            $actorEmployee,

                        actorUser:
                            $actorUser,

                        comment:
                            $comment
                    );

                    $this->assetMovementFinalizer
                        ->finalizeCompleted(
                            $instance
                        );

                    $this->assetRepairWorkflowFinalizer
                        ->finalizeCompleted(
                            $instance
                        );



                    return $instance->fresh([
                        'steps',
                        'currentStep',
                    ]);
                }


                $this->activateStep(
                    $instance,
                    $nextStep
                );


                $instance->update([
                    'current_step_id' =>
                        $nextStep->id,
                ]);


                return $this->progressAutomatedSteps(
                    $instance
                )->fresh([
                    'steps',
                    'currentStep',
                ]);
            }
        );
    }


    public function reject(
        WorkflowInstance $instance,
        ?Employee $actorEmployee = null,
        ?User $actorUser = null,
        ?string $comment = null,
        ?string $rejectionAction = null,
        ?int $returnStepId = null
    ): WorkflowInstance {

        return DB::transaction(
            function () use (
                $instance,
                $actorEmployee,
                $actorUser,
                $comment,
                $rejectionAction,
                $returnStepId
            ): WorkflowInstance {

                $instance =
                    WorkflowInstance::withoutGlobalScopes()
                        ->lockForUpdate()
                        ->findOrFail(
                            $instance->id
                        );


                $this->ensureInstancePending(
                    $instance
                );


                $step =
                    $this->getLockedCurrentStep(
                        $instance
                    );


                $this->ensureActorCanAct(
                    $instance,
                    $step,
                    $actorEmployee,
                    $actorUser
                );


                $rejectionAction =
                    $this->resolveRejectionAction(
                        $step,
                        $rejectionAction
                    );


                if (
                    $actorUser !== null
                    &&
                    $step->approval_mode === WorkflowStepClaimService::MODE_ROLE_QUEUE
                ) {
                    $this->stepClaimService->claim(
                        $step,
                        $actorUser
                    );
                }


                $fromStatus =
                    $step->status;


                $step->update([
                    'status' =>
                        'rejected',

                    'acted_at' =>
                        now(),

                    'acted_by_employee_id' =>
                        $actorEmployee?->id,

                    'acted_by_user_id' =>
                        $actorUser?->id,

                    'comment' =>
                        $comment,
                ]);


                $this->recordAction(
                    instance:
                        $instance,

                    step:
                        $step,

                    action:
                        'reject',

                    fromStatus:
                        $fromStatus,

                    toStatus:
                        'rejected',

                    actorEmployee:
                        $actorEmployee,

                    actorUser:
                        $actorUser,

                    comment:
                        $comment,

                    metadata: [
                        'rejection_action' =>
                            $rejectionAction,
                    ]
                );


                return match (
                    $rejectionAction
                ) {

                    'return_previous' =>
                        $this->returnToPreviousStep(
                            $instance,
                            $step
                        ),

                    'return_first' =>
                        $this->returnToFirstStep(
                            $instance,
                            $step
                        ),

                    'return_choose' =>
                        $this->returnToChosenStep(
                            $instance,
                            $step,
                            $returnStepId
                        ),

                    'return_requester' =>
                        $this->returnToRequester(
                            $instance,
                            $step
                        ),

                    'terminate' =>
                        $this->finishRejected(
                            $instance
                        ),

                    default =>
                        throw ValidationException::withMessages([
                            'rejection_action' =>
                                'رفتار رد این مرحله معتبر نیست.',
                        ]),
                };
            }
        );
    }


    private function returnToPreviousStep(
        WorkflowInstance $instance,
        WorkflowInstanceStep $rejectedStep
    ): WorkflowInstance {

        $previousStep =
            $this->instanceGraphService
                ->previousStep(
                    $instance,
                    $rejectedStep
                )
            ?? $this->previousStepByOrder(
                $instance,
                $rejectedStep
            );


        if ($previousStep === null) {

            return $this->finishRejected(
                $instance
            );
        }


        return $this->returnToStep(
            $instance,
            $rejectedStep,
            $previousStep
        );
    }


    private function returnToFirstStep(
        WorkflowInstance $instance,
        WorkflowInstanceStep $rejectedStep
    ): WorkflowInstance {

        $firstStep =
            WorkflowInstanceStep::query()
                ->where(
                    'workflow_instance_id',
                    $instance->id
                )
                ->orderBy(
                    'sort_order'
                )
                ->orderBy(
                    'id'
                )
                ->first();


        if (
            $firstStep === null
            ||
            (int) $firstStep->id === (int) $rejectedStep->id
        ) {

            return $this->finishRejected(
                $instance
            );
        }


        return $this->returnToStep(
            $instance,
            $rejectedStep,
            $firstStep
        );
    }


    /**
     * بازگشت به درخواست‌کننده.
     *
     * اگر گردش مرحله‌ای برای خود درخواست‌کننده داشته باشد، درخواست به همان
     * مرحله برمی‌گردد تا او آن را اصلاح و دوباره ارسال کند. اگر چنین مرحله‌ای
     * نباشد، درخواست از مرحلهٔ اول دوباره اجرا می‌شود؛ همان مقصدی که بوم با
     * خط چین به گره «شروع» نشان می‌دهد.
     */
    private function returnToRequester(
        WorkflowInstance $instance,
        WorkflowInstanceStep $rejectedStep
    ): WorkflowInstance {

        $requesterStep =
            WorkflowInstanceStep::query()
                ->where(
                    'workflow_instance_id',
                    $instance->id
                )
                ->where(
                    'approver_type',
                    'requester'
                )
                ->where(
                    'sort_order',
                    '<',
                    $rejectedStep->sort_order
                )
                ->where(
                    'id',
                    '!=',
                    $rejectedStep->id
                )
                ->orderBy(
                    'sort_order'
                )
                ->orderBy(
                    'id'
                )
                ->first();


        if ($requesterStep !== null) {

            return $this->returnToStep(
                $instance,
                $rejectedStep,
                $requesterStep
            );
        }


        return $this->returnToFirstStep(
            $instance,
            $rejectedStep
        );
    }


    private function returnToChosenStep(
        WorkflowInstance $instance,
        WorkflowInstanceStep $rejectedStep,
        ?int $returnStepId
    ): WorkflowInstance {

        if ($returnStepId === null) {

            throw ValidationException::withMessages([
                'return_step_id' =>
                    'مرحله‌ای که درخواست باید به آن برگردد را انتخاب کنید.',
            ]);
        }


        $targetStep =
            WorkflowInstanceStep::query()
                ->where(
                    'workflow_instance_id',
                    $instance->id
                )
                ->whereKey(
                    $returnStepId
                )
                ->first();


        if ($targetStep === null) {

            throw ValidationException::withMessages([
                'return_step_id' =>
                    'مرحله انتخاب‌شده در این گردش کاری وجود ندارد.',
            ]);
        }


        if (
            (int) $targetStep->id
            ===
            (int) $rejectedStep->id
        ) {

            throw ValidationException::withMessages([
                'return_step_id' =>
                    'بازگشت به همان مرحلهٔ ردشده معنا ندارد.',
            ]);
        }


        return $this->returnToStep(
            $instance,
            $rejectedStep,
            $targetStep
        );
    }


    /**
     * مرحله‌های تأییدشدهٔ بعد از مرحلهٔ بازگشته دوباره «در انتظار» می‌شوند.
     *
     * بدون این کار، بازگشت به مرحلهٔ اول فقط همان مرحله را باز می‌کرد و
     * تأیید دوبارهٔ آن از روی مرحله‌های میانیِ تأییدشده می‌پرید و درخواست
     * یک‌راست به انتهای مسیر می‌رفت.
     */
    private function resetApprovedStepsAfter(
        WorkflowInstance $instance,
        WorkflowInstanceStep $targetStep
    ): void {

        $reachableStepIds =
            $this->instanceGraphService->coversAllSteps($instance)
                ? array_values(
                    array_diff(
                        $this->instanceGraphService->reachableStepIds(
                            $instance,
                            (int) $targetStep->id
                        ),
                        [(int) $targetStep->id]
                    )
                )
                : [];


        WorkflowInstanceStep::query()
            ->where(
                'workflow_instance_id',
                $instance->id
            )
            ->where(
                'status',
                'approved'
            )
            ->where(
                'id',
                '!=',
                $targetStep->id
            )
            ->when(
                $reachableStepIds !== [],
                fn ($query) =>
                    $query->whereIn(
                        'id',
                        $reachableStepIds
                    )
            )
            ->when(
                $reachableStepIds === [],
                fn ($query) =>
                    $query->where(
                        'sort_order',
                        '>=',
                        $targetStep->sort_order
                    )
            )
            ->update([
                'status' =>
                    'waiting',

                'outcome_key' =>
                    null,

                'acted_at' =>
                    null,

                'acted_by_employee_id' =>
                    null,

                'acted_by_user_id' =>
                    null,

                'comment' =>
                    null,
            ]);
    }


    /**
     * مرحلهٔ هدف را دوباره فعال می‌کند و مرحلهٔ ردشده را در انتظار می‌گذارد.
     */
    private function returnToStep(
        WorkflowInstance $instance,
        WorkflowInstanceStep $rejectedStep,
        WorkflowInstanceStep $targetStep
    ): WorkflowInstance {

        $fromStatus =
            $targetStep->status;


        /*
        |--------------------------------------------------------------------------
        | Target step becomes active again
        |--------------------------------------------------------------------------
        */

        $targetStep->update([
            'status' =>
                'waiting',

            'acted_at' =>
                null,

            'acted_by_employee_id' =>
                null,

            'acted_by_user_id' =>
                null,

            'comment' =>
                null,
        ]);


        /*
        |--------------------------------------------------------------------------
        | Rejected step goes back to waiting
        |--------------------------------------------------------------------------
        */

        $rejectedStep->update([
            'status' =>
                'waiting',
        ]);


        $this->resetApprovedStepsAfter(
            $instance,
            $targetStep
        );


        $this->reopenSkippedSteps(
            $instance,
            $targetStep
        );


        $this->activateStep(
            $instance,
            $targetStep
        );


        $this->recordAction(
            instance:
                $instance,

            step:
                $targetStep,

            action:
                'reactivate',

            fromStatus:
                $fromStatus,

            toStatus:
                'pending',

            actorEmployee:
                null,

            actorUser:
                null,

            comment:
                'بازگشت از مرحله ردشده'
        );


        $instance->update([
            'current_step_id' =>
                $targetStep->id,
        ]);


        return $instance->fresh([
            'steps',
            'currentStep',
        ]);
    }


    /**
     * رفتارهای مجاز رد برای یک مرحله؛ اگر مرحله فقط ستون قدیمی را داشته باشد،
     * همان یک رفتار مجاز است.
     *
     * @return list<string>
     */
    private function allowedRejectionActions(
        WorkflowInstanceStep $step
    ): array {

        $configured =
            $step->settings['rejection_actions']
            ?? null;


        $allowed =
            is_array($configured)
                ? array_values(
                    array_filter(
                        $configured,
                        fn ($action) =>
                            is_string($action)
                            && array_key_exists(
                                $action,
                                self::REJECTION_LABELS
                            )
                    )
                )
                : [];


        if ($allowed === []) {

            $allowed =
                array_key_exists(
                    (string) $step->rejection_action,
                    self::REJECTION_LABELS
                )
                    ? [(string) $step->rejection_action]
                    : ['terminate'];
        }


        return $allowed;
    }


    private function resolveRejectionAction(
        WorkflowInstanceStep $step,
        ?string $requested
    ): string {

        $allowed =
            $this->allowedRejectionActions(
                $step
            );


        if (
            $requested !== null
            &&
            !in_array(
                $requested,
                $allowed,
                true
            )
        ) {

            throw ValidationException::withMessages([
                'rejection_action' =>
                    'این رفتار رد برای این مرحله مجاز نیست.',
            ]);
        }


        if ($requested !== null) {

            return $requested;
        }


        return in_array(
            (string) $step->rejection_action,
            $allowed,
            true
        )
            ? (string) $step->rejection_action
            : $allowed[0];
    }


    /**
     * گزینه‌های رد برای فرم کارتابل.
     *
     * @return list<array{key: string, label: string}>
     */
    public function rejectionChoices(
        WorkflowInstanceStep $step
    ): array {

        return array_map(
            fn (string $key) => [
                'key' => $key,
                'label' => self::REJECTION_LABELS[$key],
            ],
            $this->allowedRejectionActions(
                $step
            )
        );
    }


    /**
     * مرحلهٔ قبلی برای گردش‌هایی که بوم قابل‌اجرا ندارند.
     *
     * گردش‌های قدیمی فقط ترتیب sort_order دارند؛ همان رفتار قبلی می‌ماند
     * تا بازگشت آن‌ها تغییر نکند.
     */
    private function previousStepByOrder(
        WorkflowInstance $instance,
        WorkflowInstanceStep $rejectedStep
    ): ?WorkflowInstanceStep {

        return WorkflowInstanceStep::query()
            ->where(
                'workflow_instance_id',
                $instance->id
            )
            ->where(
                'sort_order',
                '<',
                $rejectedStep->sort_order
            )
            ->orderByDesc(
                'sort_order'
            )
            ->orderByDesc(
                'id'
            )
            ->first();
    }


    private function finishRejected(
        WorkflowInstance $instance
    ): WorkflowInstance {

        WorkflowInstanceStep::query()
            ->where(
                'workflow_instance_id',
                $instance->id
            )
            ->where(
                'status',
                'waiting'
            )
            ->update([
                'status' =>
                    'cancelled',
            ]);


        $instance->update([
            'status' =>
                'rejected',

            'current_step_id' =>
                null,

            'rejected_at' =>
                now(),
        ]);

        $this->assetRepairWorkflowFinalizer
            ->finalizeRejected(
                $instance
            );

        $this->assetMovementFinalizer
            ->finalizeRejected(
                $instance
            );

        $this->inventoryRequestWorkflowFinalizer
            ->finalizeRejected(
                $instance
            );


        return $instance->fresh([
            'steps',
            'currentStep',
        ]);
    }


    /**
     * Run system-owned workflow steps without requiring a person to press an
     * approval button.  Older workflows already contain notification,
     * condition and system-action steps, so treating them as human approvals
     * left real requests permanently pending.  Each automated transition is
     * persisted as an action, which keeps the execution trail auditable.
     */
    private function progressAutomatedSteps(
        WorkflowInstance $instance
    ): WorkflowInstance {

        $safetyCounter = 0;

        while ($instance->status === 'pending' && $safetyCounter++ < 100) {
            $currentStep = WorkflowInstanceStep::query()
                ->where('workflow_instance_id', $instance->id)
                ->whereKey($instance->current_step_id)
                ->first();

            if ($currentStep === null || !$this->isAutomatedStep($currentStep)) {
                break;
            }

            $fromStatus = $currentStep->status;
            $conditionMatches = $currentStep->step_type !== 'condition'
                || $this->conditionMatches($instance, $currentStep);

            if (!$conditionMatches && $currentStep->is_required) {
                $currentStep->update([
                    'status' => 'rejected',
                    'acted_at' => now(),
                    'comment' => 'کنترل خودکار مرحله با اطلاعات درخواست منطبق نبود.',
                ]);

                $this->recordAction(
                    instance: $instance,
                    step: $currentStep,
                    action: 'condition_failed',
                    fromStatus: $fromStatus,
                    toStatus: 'rejected',
                    comment: 'کنترل خودکار مرحله با اطلاعات درخواست منطبق نبود.'
                );

                return $this->finishRejected($instance);
            }

            $toStatus = $conditionMatches ? 'approved' : 'skipped';
            $action = match ($currentStep->step_type) {
                'notification' => 'notification_recorded',
                'condition' => $conditionMatches ? 'condition_passed' : 'condition_skipped',
                default => 'system_action_completed',
            };
            $comment = match ($currentStep->step_type) {
                'notification' => 'اعلان داخلی در تاریخچهٔ گردش‌کار ثبت شد.',
                'condition' => $conditionMatches
                    ? 'کنترل خودکار مرحله با اطلاعات درخواست منطبق بود.'
                    : 'کنترل اختیاری مرحله منطبق نبود و از آن عبور شد.',
                default => 'اقدام سیستمی مرحله اجرا و ثبت شد.',
            };

            $currentStep->update([
                'status' => $toStatus,
                'acted_at' => now(),
                'comment' => $comment,
            ]);

            $this->recordAction(
                instance: $instance,
                step: $currentStep,
                action: $action,
                fromStatus: $fromStatus,
                toStatus: $toStatus,
                comment: $comment,
                metadata: [
                    'automatic' => true,
                    'step_type' => $currentStep->step_type,
                ]
            );

            $nextStep = $this->nextWaitingStep($instance, $currentStep);

            if ($nextStep === null) {
                return $this->finishCompleted($instance, $currentStep);
            }

            $this->activateStep($instance, $nextStep);
            $instance->update(['current_step_id' => $nextStep->id]);
            $instance->refresh();
        }

        if ($safetyCounter >= 100) {
            throw ValidationException::withMessages([
                'workflow' => 'گردش‌کار بیش از حد مرحلهٔ خودکار متوالی دارد و برای جلوگیری از حلقه متوقف شد.',
            ]);
        }

        return $instance;
    }


    private function isAutomatedStep(WorkflowInstanceStep $step): bool
    {
        return in_array($step->step_type, ['notification', 'condition'], true)
            || ($step->step_type === 'action' && $step->approver_type === 'system');
    }


    /**
     * گام بعدی گردش‌کار.
     *
     * اگر نمونه snapshot گراف داشته باشد، یال‌های همان نسخه تعیین‌کننده‌اند؛
     * در غیر این صورت (گردش قدیمی یا بوم ناقص) ترتیب خطی sort_order ادامه
     * می‌یابد تا رفتار درخواست‌های موجود تغییر نکند.
     */
    private function nextStepAfter(
        WorkflowInstance $instance,
        WorkflowInstanceStep $step,
        ?string $transitionKey = null
    ): ?WorkflowInstanceStep {

        $resolution =
            $this->instanceGraphService
                ->advance(
                    $instance,
                    $step,
                    $transitionKey
                );


        if ($resolution['handled']) {
            return $resolution['step'];
        }


        return WorkflowInstanceStep::query()
            ->where('workflow_instance_id', $instance->id)
            ->where('sort_order', '>', $step->sort_order)
            ->where('status', 'waiting')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();
    }


    private function nextWaitingStep(
        WorkflowInstance $instance,
        WorkflowInstanceStep $currentStep
    ): ?WorkflowInstanceStep {
        return $this->nextStepAfter(
            $instance,
            $currentStep
        );
    }


        /**
     * مراحل مسیر انتخاب‌نشده پس از پایان گردش دیگر اجرا نمی‌شوند.
     *
     * بدون این کار برای همیشه «در انتظار» می‌مانند و کارتابل و روند
     * گردش، مرحله‌ای را نشان می‌دهد که هیچ‌وقت اجرا نمی‌شود.
     */
    private function skipWaitingSteps(WorkflowInstance $instance, array $keepStepIds = []): void
    {
        WorkflowInstanceStep::query()
            ->where('workflow_instance_id', $instance->id)
            ->where('status', 'waiting')
            ->when($keepStepIds !== [], fn ($query) => $query->whereNotIn('id', $keepStepIds))
            ->update(['status' => 'skipped']);
    }


    /**
     * بازگشت به مرحلهٔ قبل، شاخهٔ کنارگذاشته را دوباره در دسترس می‌گذارد.
     *
     * مرحله‌هایی که «رد شد» گرفته‌اند و از مرحلهٔ بازگشته قابل دسترسی‌اند
     * دوباره «در انتظار» می‌شوند؛ وگرنه با تصمیم تازه هرگز فعال نمی‌شدند.
     */
    private function reopenSkippedSteps(
        WorkflowInstance $instance,
        WorkflowInstanceStep $targetStep
    ): void {

        $reachableStepIds =
            $this->instanceGraphService->coversAllSteps($instance)
                ? $this->instanceGraphService->reachableStepIds(
                    $instance,
                    (int) $targetStep->id
                )
                : [];


        WorkflowInstanceStep::query()
            ->where('workflow_instance_id', $instance->id)
            ->where('status', 'skipped')
            ->when(
                $reachableStepIds !== [],
                fn ($query) => $query->whereIn('id', $reachableStepIds)
            )
            ->update(['status' => 'waiting']);
    }


    /**
     * مراحلی که از گام بعدی قابل دسترسی نیستند، روی شاخهٔ انتخاب‌نشده‌اند.
     *
     * بدون گراف یا با بوم ناقص، ترتیب خطی ممکن است هر مرحله را برساند؛ پس
     * هیچ مرحله‌ای رد نمی‌شود.
     */
    private function skipUnreachableSteps(
        WorkflowInstance $instance,
        ?WorkflowInstanceStep $nextStep
    ): void {

        if ($nextStep === null) {
            $this->skipWaitingSteps($instance);

            return;
        }


        if (!$this->instanceGraphService->coversAllSteps($instance)) {
            return;
        }


        $keepStepIds =
            $this->instanceGraphService
                ->reachableStepIds(
                    $instance,
                    (int) $nextStep->id
                );


        if ($keepStepIds === []) {
            return;
        }


        $this->skipWaitingSteps(
            $instance,
            $keepStepIds
        );
    }


    private function finishCompleted(
        WorkflowInstance $instance,
        WorkflowInstanceStep $lastStep
    ): WorkflowInstance {

        $this->skipWaitingSteps($instance);


        $instance->update([
            'status' => 'completed',
            'current_step_id' => null,
            'completed_at' => now(),
        ]);

        $this->recordAction(
            instance: $instance,
            step: $lastStep,
            action: 'complete',
            fromStatus: 'pending',
            toStatus: 'completed',
            comment: 'گردش‌کار پس از اجرای مراحل خودکار تکمیل شد.',
            metadata: ['automatic' => true]
        );

        $this->assetMovementFinalizer->finalizeCompleted($instance);
        $this->assetRepairWorkflowFinalizer->finalizeCompleted($instance);

        return $instance->fresh(['steps', 'currentStep']);
    }


    /**
     * شرط مرحلهٔ «شرط»؛ همان ارزیاب یال‌های بوم تا هر دو یک معنی داشته باشند.
     */
    private function conditionMatches(
        WorkflowInstance $instance,
        WorkflowInstanceStep $step
    ): bool {

        return $this->conditionEvaluator->matches(
            $step->conditions,
            $instance->context ?? []
        );
    }


    private function recordAction(
        WorkflowInstance $instance,
        ?WorkflowInstanceStep $step,
        string $action,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        ?Employee $actorEmployee = null,
        ?User $actorUser = null,
        ?string $comment = null,
        array $metadata = []
    ): WorkflowStepAction {

        return WorkflowStepAction::query()
            ->create([
                'workflow_instance_id' =>
                    $instance->id,

                'workflow_instance_step_id' =>
                    $step?->id,

                'action' =>
                    $action,

                'from_status' =>
                    $fromStatus,

                'to_status' =>
                    $toStatus,

                'actor_employee_id' =>
                    $actorEmployee?->id,

                'actor_user_id' =>
                    $actorUser?->id,

                'comment' =>
                    $comment,

                'metadata' =>
                    $metadata ?: null,

                'acted_at' =>
                    now(),
            ]);
    }

    /**
     * برداشتن کار از صف نقش یا ثبت امضای یکی از اعضای نقش.
     *
     * @return bool true یعنی مرحله هنوز باز است و نباید جلو برود.
     */
    private function registerRoleQueueParticipation(
        WorkflowInstance $instance,
        WorkflowInstanceStep $step,
        ?Employee $actorEmployee,
        ?User $actorUser
    ): bool {

        if (
            $actorUser === null
            || !$this->stepClaimService->isRoleQueueStep($step)
        ) {
            return false;
        }


        if ($step->approval_mode === WorkflowStepClaimService::MODE_ROLE_ALL) {

            $this->stepClaimService->recordSignature(
                $step,
                $actorUser
            );


            if ($this->stepClaimService->allRoleUsersSigned($step)) {
                return false;
            }


            $this->recordAction(
                instance: $instance,
                step: $step,
                action: 'role_signature',
                fromStatus: 'pending',
                toStatus: 'pending',
                actorEmployee: $actorEmployee,
                actorUser: $actorUser,
                comment: 'امضای یکی از اعضای نقش ثبت شد؛ در انتظار سایر اعضا.',
                metadata: [
                    'approval_mode' => WorkflowStepClaimService::MODE_ROLE_ALL,
                    'remaining' => $this->stepClaimService->remainingSignatures($step),
                ]
            );


            return true;
        }


        $this->stepClaimService->claim(
            $step,
            $actorUser
        );


        return false;
    }


    /**
     * شاخهٔ انتخابیِ مرحلهٔ «همهٔ نقش».
     *
     * امضای میانی مرحله را جلو نمی‌برد؛ اگر کلید شاخه روی مرحله ذخیره نشود،
     * انتخاب امضاکنندهٔ اول با امضای نفر آخر از دست می‌رفت و درخواست بی‌صدا
     * از یال پیش‌فرض می‌رفت. کلید روی outcome_key همان مرحله می‌ماند و
     * امضاهای بعدی یا همان را تکرار می‌کنند یا دوباره انتخاب نمی‌کنند.
     */
    private function rememberRoleAllBranch(
        WorkflowInstance $instance,
        WorkflowInstanceStep $step,
        ?string $transitionKey
    ): ?string {

        if (
            $step->approval_mode
            !==
            WorkflowStepClaimService::MODE_ROLE_ALL
        ) {
            return $transitionKey;
        }


        $requested =
            $this->instanceGraphService
                ->normalizeTransitionKey(
                    $transitionKey
                );


        $recorded =
            $this->instanceGraphService
                ->normalizeTransitionKey(
                    $step->outcome_key
                );


        if ($requested === null) {
            return $recorded;
        }


        if (
            $recorded !== null
            && $recorded !== $requested
        ) {

            throw ValidationException::withMessages([
                'transition_key' =>
                    'این مرحله با شاخهٔ دیگری تأیید شده است؛ همان شاخهٔ انتخاب‌شده را تأیید کنید.',
            ]);
        }


        $available =
            array_column(
                $this->instanceGraphService->transitionOptions(
                    $instance,
                    $step
                ),
                'key'
            );


        if (
            !in_array(
                $requested,
                $available,
                true
            )
        ) {

            throw ValidationException::withMessages([
                'transition_key' =>
                    'شاخهٔ انتخاب‌شده در این مرحله وجود ندارد؛ صفحهٔ تأیید را دوباره باز کنید.',
            ]);
        }


        if ($recorded !== $requested) {
            $step->update([
                'outcome_key' => $requested,
            ]);
        }


        return $requested;
    }


    private function approvalModeFor(
        WorkflowStep $step
    ): string {

        $mode =
            $step->settings['approval_mode']
            ?? null;


        return in_array(
            $mode,
            [
                WorkflowStepClaimService::MODE_SINGLE,
                WorkflowStepClaimService::MODE_ROLE_QUEUE,
                WorkflowStepClaimService::MODE_ROLE_ALL,
            ],
            true
        )
            ? $mode
            : WorkflowStepClaimService::MODE_SINGLE;
    }


    private function ensureInstancePending(
        WorkflowInstance $instance
    ): void {

        if (
            $instance->status
            !==
            'pending'
        ) {

            throw ValidationException::withMessages([
                'workflow' =>
                    'این گردش کاری دیگر در وضعیت قابل اقدام نیست.',
            ]);
        }
    }


    private function getLockedCurrentStep(
        WorkflowInstance $instance
    ): WorkflowInstanceStep {

        if (
            $instance->current_step_id
            ===
            null
        ) {

            throw ValidationException::withMessages([
                'step' =>
                    'مرحله جاری گردش کاری مشخص نیست.',
            ]);
        }


        $step =
            WorkflowInstanceStep::query()
                ->where(
                    'workflow_instance_id',
                    $instance->id
                )
                ->whereKey(
                    $instance->current_step_id
                )
                ->lockForUpdate()
                ->first();


        if ($step === null) {

            throw ValidationException::withMessages([
                'step' =>
                    'مرحله جاری گردش کاری معتبر نیست.',
            ]);
        }


        if (
            $step->status
            !==
            'pending'
        ) {

            throw ValidationException::withMessages([
                'step' =>
                    'مرحله جاری در وضعیت انتظار اقدام نیست.',
            ]);
        }


        return $step;
    }


    private function ensureActorCanAct(
        WorkflowInstance $instance,
        WorkflowInstanceStep $step,
        ?Employee $actorEmployee,
        ?User $actorUser
    ): void {

        /*
        |--------------------------------------------------------------------------
        | System step
        |--------------------------------------------------------------------------
        */

        if (
            $step->approver_type
            ===
            'system'
        ) {
            return;
        }


        if (
            $actorEmployee === null
            &&
            $actorUser === null
        ) {

            throw ValidationException::withMessages([
                'actor' =>
                    'عامل انجام عملیات مشخص نشده است.',
            ]);
        }


        if (
            $actorEmployee !== null
            &&
            (int) $actorEmployee->company_id
            !==
            (int) $instance->company_id
        ) {

            throw ValidationException::withMessages([
                'actor' =>
                    'پرسنل اقدام‌کننده متعلق به شرکت این گردش کاری نیست.',
            ]);
        }


        if (
            $actorUser !== null
            &&
            !$actorUser->isSuperAdmin()
            &&
            (int) $actorUser->company_id
            !==
            (int) $instance->company_id
        ) {

            throw ValidationException::withMessages([
                'actor' =>
                    'کاربر اقدام‌کننده متعلق به شرکت این گردش کاری نیست.',
            ]);
        }


        $employeeMatches =
            $actorEmployee !== null
            &&
            $step->resolved_employee_id !== null
            &&
            (int) $actorEmployee->id
            ===
            (int) $step->resolved_employee_id;


        $roleMatches =
            $actorUser !== null
            &&
            $step->resolved_role_id !== null
            &&
            $this->stepClaimService->isRoleQueueStep($step)
            &&
            (int) $actorUser->role_id
            ===
            (int) $step->resolved_role_id;


        if (
            $roleMatches
            &&
            $step->approval_mode === WorkflowStepClaimService::MODE_ROLE_QUEUE
            &&
            $step->claimed_by_user_id !== null
            &&
            (int) $step->claimed_by_user_id !== (int) $actorUser->id
        ) {

            throw ValidationException::withMessages([
                'actor' =>
                    'این مرحله توسط کاربر دیگری از نقش شما برداشته شده است.',
            ]);
        }


        if (
            $roleMatches
            &&
            $step->approval_mode === WorkflowStepClaimService::MODE_ROLE_ALL
            &&
            $this->stepClaimService->hasSigned($step, $actorUser)
        ) {

            throw ValidationException::withMessages([
                'actor' =>
                    'امضای شما قبلاً برای این مرحله ثبت شده است.',
            ]);
        }


        $userMatches =
            $actorUser !== null
            &&
            $step->resolved_user_id !== null
            &&
            (int) $actorUser->id
            ===
            (int) $step->resolved_user_id;


        if (
            !$employeeMatches
            &&
            !$userMatches
            &&
            !$roleMatches
        ) {

            throw ValidationException::withMessages([
                'actor' =>
                    'شما تأییدکننده مجاز این مرحله نیستید.',
            ]);
        }
    }
}
