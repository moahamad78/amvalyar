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


        return User::withoutGlobalScopes()
            ->where(
                'company_id',
                $step->instance->company_id
            )
            ->where(
                'role_id',
                $step->resolved_role_id
            )
            ->where(
                'is_active',
                true
            )
            ->pluck('id')
            ->map(
                fn ($id): int => (int) $id
            )
            ->all();
    }


    public function remainingSignatures(
        WorkflowInstanceStep $step
    ): int {

        $activeUserIds =
            $this->activeRoleUserIds(
                $step
            );


        $signedUserIds =
            WorkflowStepClaim::query()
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
                ->all();


        return max(
            0,
            count(
                array_diff(
                    $activeUserIds,
                    $signedUserIds
                )
            )
        );
    }


    public function allRoleUsersSigned(
        WorkflowInstanceStep $step
    ): bool {

        return $this->remainingSignatures(
            $step
        ) === 0;
    }
}
