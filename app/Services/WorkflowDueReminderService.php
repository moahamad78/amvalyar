<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\WorkflowInstance;
use App\Models\WorkflowInstanceStep;
use App\Models\WorkflowStepAction;
use Illuminate\Support\Facades\DB;

/**
 * یادآوری و تشدید مراحل گذشته از مهلت.
 *
 * اگر مرحله‌ای از due_at بگذرد یک بار «یادآوری» ثبت می‌شود. اگر یک دورهٔ
 * کامل دیگر (به اندازهٔ due_hours همان مرحله یا ۲۴ ساعت پیش‌فرض) هم بی‌اقدام
 * بماند، یک بار «تشدید» ثبت می‌شود. هر دو رویداد در تاریخچهٔ همان مرحله
 * می‌مانند و تکرار نمی‌شوند؛ فعال‌شدن دوبارهٔ مرحله هر دو نشانه را صفر می‌کند.
 */
final class WorkflowDueReminderService
{
    private const DEFAULT_ESCALATION_HOURS = 24;

    /** @return array{reminded: int, escalated: int} */
    public function run(): array
    {
        $now = now();
        $counts = ['reminded' => 0, 'escalated' => 0];

        $pendingInstanceIds = WorkflowInstance::withoutGlobalScopes()
            ->where('status', 'pending')
            ->select('id');

        $steps = WorkflowInstanceStep::query()
            ->where('status', 'pending')
            ->whereNotNull('due_at')
            ->whereIn('workflow_instance_id', $pendingInstanceIds)
            ->where(function ($query) use ($now): void {
                $query->where('reminded_at', null)
                    ->orWhere('escalated_at', null);
            })
            ->where('due_at', '<=', $now)
            ->orderBy('id')
            ->get();

        foreach ($steps as $step) {
            $escalateAt = $step->due_at->copy()->addHours(
                max(1, (int) ($step->due_hours ?: self::DEFAULT_ESCALATION_HOURS))
            );

            DB::transaction(function () use ($step, $now, $escalateAt, &$counts): void {
                $reminded = false;
                $escalated = false;

                if ($step->reminded_at === null) {
                    $reminded = true;
                }

                if ($step->escalated_at === null && $now->greaterThanOrEqualTo($escalateAt)) {
                    $escalated = true;
                }

                if (!$reminded && !$escalated) {
                    return;
                }

                $step->update([
                    'reminded_at' => $reminded ? $now : $step->reminded_at,
                    'escalated_at' => $escalated ? $now : $step->escalated_at,
                ]);

                if ($reminded) {
                    $this->record($step, 'sla_reminder', [
                        'due_at' => $step->due_at?->toDateTimeString(),
                        'overdue_hours' => round($step->due_at->diffInMinutes($now) / 60, 1),
                    ]);

                    $counts['reminded']++;
                }

                if ($escalated) {
                    $this->record($step, 'sla_escalated', [
                        'due_at' => $step->due_at?->toDateTimeString(),
                        'escalate_at' => $escalateAt->toDateTimeString(),
                        'resolved_user_id' => $step->resolved_user_id,
                        'resolved_role_id' => $step->resolved_role_id,
                    ]);

                    $counts['escalated']++;
                }
            });
        }

        return $counts;
    }

    /** @param array<string, mixed> $metadata */
    private function record(WorkflowInstanceStep $step, string $action, array $metadata): void
    {
        WorkflowStepAction::query()->create([
            'workflow_instance_id' => $step->workflow_instance_id,
            'workflow_instance_step_id' => $step->id,
            'action' => $action,
            'from_status' => 'pending',
            'to_status' => 'pending',
            'comment' => $action === 'sla_reminder'
                ? 'یادآوری: مهلت اقدام این مرحله به پایان رسیده است.'
                : 'تشدید: این مرحله بیش از یک دورهٔ مهلت خود در انتظار مانده است.',
            'metadata' => $metadata,
            'acted_at' => now(),
        ]);
    }
}
