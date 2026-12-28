<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Models\WorkflowInstanceStep;
use App\Models\WorkflowStepClaim;
use Illuminate\Validation\ValidationException;

/**
 * نقش‌محور کردن مرحلهٔ تأیید:
 *
 * role_queue = صف نقش؛ هر دارندهٔ واجد نقش کار را می‌بیند و برمی‌دارد.
 * role_all   = همهٔ دارندگان فعال نقش باید امضا کنند.
 *
 * این سرویس فقط تخصیص/امضا را نگه می‌دارد؛ گذار گردش‌کار در
 * WorkflowRuntimeService انجام می‌شود.
 */
final class WorkflowStepClaimService
{
    public const MODE_SINGLE = 'single';
    public const MODE_ROLE_QUEUE = 'role_queue';
    public const MODE_ROLE_ALL = 'role_all';

    /**
     * مجوزی که مسیر تأیید را باز می‌کند (routes/web.php: approvals.act).
     */
    public const APPROVAL_PERMISSION = 'approvals.act';


    public function isRoleQueueStep(
        WorkflowInstanceStep $step
    ): bool {

        return in_array(
            $step->approval_mode,
            [
                self::MODE_ROLE_QUEUE,
                self::MODE_ROLE_ALL,
            ],
            true
        );
    }


    /**
     * فقط کاربر با مجوز approvals.act می‌تواند مرحله یا شاخهٔ تأیید را
     * ببیند و روی آن اقدام کند.
     */
    public function canApprove(
        User $user
    ): bool {

        return $user->hasPermission(
            self::APPROVAL_PERMISSION
        );
    }


    public function assertCanApprove(
        User $user
    ): void {

        if ($this->canApprove($user)) {
            return;
        }


        abort(
            403,
            'برای اقدام روی تأییدها به مجوز تأیید (approvals.act) نیاز است.'
        );
    }


    /**
     * مرحلهٔ صف نقش را به کاربر جاری قفل می‌کند تا دو نفر همزمان
     * یک کار را برندارند.
     */
    public function claim(
        WorkflowInstanceStep $step,
        User $user
    ): void {

        if (
            $step->approval_mode
            !==
            self::MODE_ROLE_QUEUE
        ) {
            return;
        }


        $step->refresh();


        if (
            $step->claimed_by_user_id !== null
            &&
            (int) $step->claimed_by_user_id
            !==
            (int) $user->id
        ) {

            throw ValidationException::withMessages([
                'step' =>
                    'این مرحله توسط کاربر دیگری از نقش شما برداشته شده است.',
            ]);
        }


        if ($step->claimed_by_user_id === null) {

            $step->update([
                'claimed_by_user_id' => $user->id,
                'claimed_at' => now(),
            ]);
        }


        $this->recordSignature(
            $step,
            $user
        );
    }


    /**
     * آزادسازی قفل و امضاهای مرحله.
     *
     * وقتی مرحله‌ای پس از رد شدن یا بازگشت دوباره فعال می‌شود، دور تازه‌ای از
     * تأیید شروع می‌شود. اگر قفل و امضاهای دور قبلی باقی بمانند، صف نقش برای
     * سایر دارندگان قفل می‌ماند و مرحلهٔ چندامضایی بدون امضای همه عبور می‌کند.
     */
    public function release(
        WorkflowInstanceStep $step
    ): void {

        $hasActiveClaims =
            WorkflowStepClaim::query()
                ->where(
                    'workflow_instance_step_id',
                    $step->id
                )
                ->whereNull(
                    'released_at'
                )
                ->exists();


        if (
            !$hasActiveClaims
            && $step->claimed_by_user_id === null
            && $step->claimed_at === null
        ) {
            return;
        }


        WorkflowStepClaim::query()
            ->where(
                'workflow_instance_step_id',
                $step->id
            )
            ->whereNull(
                'released_at'
            )
            ->update([
                'released_at' => now(),
            ]);


        if (
            $step->claimed_by_user_id !== null
            || $step->claimed_at !== null
        ) {
            $step->update([
                'claimed_by_user_id' => null,
                'claimed_at' => null,
            ]);
        }
    }


    public function recordSignature(
        WorkflowInstanceStep $step,
        User $user
    ): WorkflowStepClaim {

        return WorkflowStepClaim::query()
            ->firstOrCreate(
                [
                    'workflow_instance_step_id' => $step->id,
                    'user_id' => $user->id,
                ],
                [
                    'claimed_at' => now(),
                ]
            );
    }


    public function hasSigned(
        WorkflowInstanceStep $step,
        User $user
    ): bool {

        return WorkflowStepClaim::query()
            ->where(
                'workflow_instance_step_id',
                $step->id
            )
            ->where(
                'user_id',
                $user->id
            )
            ->whereNull(
                'released_at'
            )
            ->exists();
    }


    /**
     * کاربران فعالِ یک نقش که واقعاً مجاز به تأیید هستند.
     *
     * عضویت در نقش به‌تنهایی یعنی تأییدکننده بودن نیست؛ مسیر تأیید با
     * permission:approvals.act محافظت می‌شود. عضوی که این مجوز را ندارد
     * هرگز نمی‌تواند امضا کند، پس شمردنش مرحلهٔ «همهٔ نقش» را قفل می‌کند.
     *
     * @return array<int, int>
     */
    public function roleUserIdsWithApprovalPermission(
        int $companyId,
        int $roleId
    ): array {

        return User::withoutGlobalScopes()
            ->where(
                'company_id',
                $companyId
            )
            ->where(
                'role_id',
                $roleId
            )
            ->where(
                'is_active',
                true
            )
            ->with([
                'role' => fn ($query) => $query->withoutGlobalScope(
                    'tenant-role'
                ),
                'role.permissions',
            ])
            ->get()
            ->filter(
                fn (User $user): bool => $user->hasPermission(
                    self::APPROVAL_PERMISSION
                )
            )
            ->pluck('id')
            ->map(
                fn ($id): int => (int) $id
            )
            ->values()
            ->all();
    }


    /**
     * @return array<int, int>
     */
    public function activeRoleUserIds(
        WorkflowInstanceStep $step
    ): array {

        if ($step->resolved_role_id === null) {
            return [];
        }


        $step->loadMissing(
            'instance'
        );


        return $this->roleUserIdsWithApprovalPermission(
            (int) $step->instance->company_id,
            (int) $step->resolved_role_id
        );
    }


    public function remainingSignatures(
        WorkflowInstanceStep $step
    ): int {

        return count(
            array_diff(
                $this->activeRoleUserIds($step),
                $this->signedUserIds($step)
            )
        );
    }


    public function allRoleUsersSigned(
        WorkflowInstanceStep $step
    ): bool {

        $approverIds =
            $this->activeRoleUserIds(
                $step
            );


        /*
         * نقشِ بدون تأییدکنندهٔ مجاز یعنی «همه امضا کرده‌اند» نیست؛ وگرنه
         * مرحله بی‌آنکه کسی امضا کند عبور می‌کند.
         */

        return $approverIds !== []
            && array_diff(
                $approverIds,
                $this->signedUserIds($step)
            ) === [];
    }


    /**
     * کاربرانی که امضای فعال (آزاد‌نشده) روی این مرحله دارند.
     *
     * @return array<int, int>
     */
    private function signedUserIds(
        WorkflowInstanceStep $step
    ): array {

        return WorkflowStepClaim::query()
            ->where(
                'workflow_instance_step_id',
                $step->id
            )
            ->whereNull(
                'released_at'
            )
            ->pluck('user_id')
            ->map(
                fn ($id): int => (int) $id
            )
            ->values()
            ->all();
    }
}
