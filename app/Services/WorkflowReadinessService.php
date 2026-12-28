<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowStep;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Checks whether a workflow can safely be used for new requests.
 *
 * Workflow instances keep a snapshot, but a broken design would still harm
 * every request started after it is published. This service keeps that check
 * close to the runtime rules and exposes human-readable results to Studio.
 */
final class WorkflowReadinessService
{
    /**
     * @return array{ready: bool, blockers: list<array{title: string, message: string}>, warnings: list<array{title: string, message: string}>, checks: list<array{ok: bool, title: string, message: string}>}
     */
    public function evaluate(Workflow $workflow): array
    {
        $workflow->loadMissing('steps');

        /** @var Collection<int, WorkflowStep> $steps */
        $steps = $workflow->steps
            ->where('is_active', true)
            ->values();

        $blockers = [];
        $warnings = [];
        $checks = [];

        if ($steps->isEmpty()) {
            $blockers[] = $this->finding(
                'حداقل یک مرحلهٔ فعال لازم است',
                'برای انتشار، یک مرحلهٔ تأیید یا اقدامِ فعال اضافه کنید.'
            );
        } else {
            $checks[] = $this->check(
                true,
                'مسیر اجرا تعریف شده است',
                number_format($steps->count()).' مرحلهٔ فعال به ترتیب اجرا می‌شود.'
            );
        }

        foreach ($steps as $step) {
            $prefix = 'مرحله «'.$step->name.'»';

            if (in_array($step->step_type, ['approval', 'action'], true) && blank($step->approver_type)) {
                $blockers[] = $this->finding(
                    $prefix.' مسئول ندارد',
                    'یک مسئول اجرایی برای این مرحله انتخاب کنید.'
                );

                continue;
            }

            if ($step->step_type === 'approval' && $step->approver_type === 'system') {
                $blockers[] = $this->finding(
                    $prefix.' به سیستم سپرده شده است',
                    'مرحلهٔ تأیید باید یک شخص، نقش یا مسئول سازمانی داشته باشد.'
                );
            }

            if (in_array($step->approver_type, ['employee', 'department_manager', 'asset_manager', 'warehouse_manager'], true)) {
                $this->checkEmployee($workflow, $step, $prefix, $blockers);
            }

            if ($step->approver_type === 'role') {
                $this->checkRole($workflow, $step, $prefix, $blockers, $warnings);
            }

            if ($step->approver_type === 'warehouse_manager' && blank($step->approver_reference_id)) {
                $warnings[] = $this->finding(
                    $prefix.' به مسئول سایت وابسته است',
                    'برای درخواست‌های دارای سایت، مسئول انبار همان سایت تعیین می‌شود؛ برای موارد بدون سایت یک پرسنل پشتیبان انتخاب کنید.'
                );
            }

            if (in_array($step->approver_type, ['direct_manager', 'requester'], true)) {
                $warnings[] = $this->finding(
                    $prefix.' به اطلاعات درخواست وابسته است',
                    'پیش از ثبت درخواست، مدیر مستقیم و مشخصات درخواست‌کننده را کامل نگه دارید.'
                );
            }

            if ($step->step_type === 'condition' && empty($step->conditions)) {
                $warnings[] = $this->finding(
                    $prefix.' شرط مشخصی ندارد',
                    'این کنترل خودکار در عمل همواره عبور می‌کند؛ شرط آن را بازبینی کنید یا مرحله را غیرفعال کنید.'
                );
            }

            if ($step->step_type === 'notification' && empty($step->settings)) {
                $warnings[] = $this->finding(
                    $prefix.' کانال اعلان ندارد',
                    'فعلاً این مرحله فقط در سابقه ثبت می‌شود؛ برای ارسال پیام یا ایمیل، تنظیمات کانال اعلان را مشخص کنید.'
                );
            }

            if ($step->step_type === 'action' && $step->approver_type === 'system' && empty($step->settings)) {
                $warnings[] = $this->finding(
                    $prefix.' اقدام سیستمیِ تعریف‌نشده دارد',
                    'این مرحله فقط سابقهٔ اقدام ثبت می‌کند؛ تنظیم خودکار آن را پیش از استفاده بازبینی کنید.'
                );
            }
        }

        if ($blockers === []) {
            $checks[] = $this->check(
                true,
                'مسئولیت مراحل بررسی شد',
                'برای همهٔ مراحل انسانی، مسئول قابل تشخیص است.'
            );
        }

        if (!$workflow->is_active) {
            $checks[] = $this->check(
                true,
                'پیش‌نویس هنوز منتشر نشده است',
                'پس از رفع موارد بالا، آن را برای درخواست‌های جدید منتشر کنید.'
            );
        }

        return [
            'ready' => $blockers === [],
            'blockers' => $blockers,
            'warnings' => $warnings,
            'checks' => $checks,
        ];
    }

    public function assertPublishable(Workflow $workflow): void
    {
        $result = $this->evaluate($workflow);

        if ($result['ready']) {
            return;
        }

        throw ValidationException::withMessages([
            'workflow' => collect($result['blockers'])
                ->map(fn (array $item): string => $item['title'].': '.$item['message'])
                ->implode(' '),
        ]);
    }

    /** @param list<array{title: string, message: string}> $blockers */
    private function checkEmployee(Workflow $workflow, WorkflowStep $step, string $prefix, array &$blockers): void
    {
        if (blank($step->approver_reference_id)) {
            $blockers[] = $this->finding($prefix.' پرسنل مسئول ندارد', 'یک پرسنل فعالِ همین شرکت را انتخاب کنید.');

            return;
        }

        $exists = Employee::withoutGlobalScopes()
            ->whereKey($step->approver_reference_id)
            ->where('company_id', $workflow->company_id)
            ->where('is_active', true)
            ->exists();

        if (!$exists) {
            $blockers[] = $this->finding($prefix.' به پرسنل غیرفعال یا نامعتبر وصل است', 'مسئول مرحله را به یک پرسنل فعال همین شرکت تغییر دهید.');
        }
    }

    /**
     * @param list<array{title: string, message: string}> $blockers
     * @param list<array{title: string, message: string}> $warnings
     */
    private function checkRole(Workflow $workflow, WorkflowStep $step, string $prefix, array &$blockers, array &$warnings): void
    {
        if (blank($step->approver_reference_id)) {
            $blockers[] = $this->finding($prefix.' نقش مسئول ندارد', 'یک نقش فعال برای این مرحله انتخاب کنید.');

            return;
        }

        $roleExists = Role::withoutGlobalScopes()
            ->whereKey($step->approver_reference_id)
            ->where('is_active', true)
            ->where(function ($query) use ($workflow): void {
                $query->where('company_id', $workflow->company_id)
                    ->orWhere(function ($system): void {
                        $system->whereNull('company_id')->where('is_system', true);
                    });
            })
            ->exists();

        $hasAssignee = $roleExists && User::withoutGlobalScopes()
            ->where('company_id', $workflow->company_id)
            ->where('role_id', $step->approver_reference_id)
            ->where('is_active', true)
            ->exists();

        if (!$roleExists) {
            $blockers[] = $this->finding($prefix.' نقش نامعتبر دارد', 'نقش مسئول را از نقش‌های فعال شرکت انتخاب کنید.');
        } elseif (!$hasAssignee) {
            $blockers[] = $this->finding($prefix.' جانشین فعال ندارد', 'حداقل یک کاربر فعال با نقش انتخاب‌شده ایجاد یا فعال کنید.');
        } elseif (app(WorkflowStepClaimService::class)->roleUserIdsWithApprovalPermission(
            (int) $workflow->company_id,
            (int) $step->approver_reference_id
        ) === []) {
            $warnings[] = $this->finding(
                $prefix.' تأییدکنندهٔ مجاز ندارد',
                'کاربران فعال این نقش مجوز approvals.act ندارند؛ در صورت شروع گردش، این مرحله در کارتابل متوقف می‌شود.'
            );
        }
    }

    /** @return array{title: string, message: string} */
    private function finding(string $title, string $message): array
    {
        return compact('title', 'message');
    }

    /** @return array{ok: bool, title: string, message: string} */
    private function check(bool $ok, string $title, string $message): array
    {
        return compact('ok', 'title', 'message');
    }
}
