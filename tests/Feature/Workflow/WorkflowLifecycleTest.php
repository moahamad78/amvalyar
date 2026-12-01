<?php

declare(strict_types=1);

namespace Tests\Feature\Workflow;

use App\Http\Controllers\WorkflowController;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowStep;
use App\Services\AuditLogService;
use App\Services\WorkflowReadinessService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

final class WorkflowLifecycleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_ready_draft_can_be_published_and_made_default(): void
    {
        [$workflow, $actor, $employee] = $this->readyDraft('PUBLISH');

        $request = Request::create('/workflows/'.$workflow->id.'/publish', 'POST', [
            'make_default' => '1',
        ]);
        $request->setUserResolver(static fn () => $actor);

        $response = app(WorkflowController::class)->publish(
            $request,
            $workflow,
            app(AuditLogService::class),
            app(WorkflowReadinessService::class)
        );

        self::assertSame(route('workflows.edit', $workflow), $response->getTargetUrl());
        self::assertTrue($workflow->fresh()->is_active);
        self::assertTrue($workflow->fresh()->is_default);
        self::assertSame(2, (int) $workflow->fresh()->version);
        self::assertSame($employee->id, (int) $workflow->fresh()->steps()->firstOrFail()->approver_reference_id);
    }

    public function test_duplicate_creates_an_inactive_independent_draft_with_its_steps(): void
    {
        [$workflow, $actor] = $this->readyDraft('COPY');

        $request = Request::create('/workflows/'.$workflow->id.'/duplicate-draft', 'POST');
        $request->setUserResolver(static fn () => $actor);

        $response = app(WorkflowController::class)->duplicateDraft(
            $request,
            $workflow,
            app(AuditLogService::class)
        );

        $copy = Workflow::withoutGlobalScopes()
            ->where('company_id', $workflow->company_id)
            ->where('name', $workflow->name.' — پیش‌نویس')
            ->firstOrFail();

        self::assertSame(route('workflows.edit', $copy), $response->getTargetUrl());
        self::assertFalse($copy->is_active);
        self::assertFalse($copy->is_default);
        self::assertNotSame($workflow->code, $copy->code);
        self::assertSame(1, $copy->steps()->count());
        self::assertSame(
            $workflow->steps()->firstOrFail()->name,
            $copy->steps()->firstOrFail()->name
        );
    }

    /** @return array{0: Workflow, 1: User, 2: Employee} */
    private function readyDraft(string $prefix): array
    {
        $suffix = strtoupper(substr(str_replace('.', '', uniqid('', true)), -8));
        $company = Company::withoutGlobalScopes()->create([
            'name' => 'شرکت آزمون چرخه '.$prefix.' '.$suffix,
            'code' => $prefix.'-'.$suffix,
            'is_active' => true,
        ]);
        $actor = User::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'مدیر آزمون چرخه',
            'username' => strtolower($prefix).'-manager-'.$suffix,
            'email' => strtolower($prefix).'-manager-'.$suffix.'@example.test',
            'password' => bcrypt('test-password'),
            'is_active' => true,
            // A super administrator is intentionally not eligible to be a
            // company employee. This actor exercises the company-admin path.
            'is_super_admin' => false,
        ]);
        $employee = Employee::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'user_id' => $actor->id,
            'personnel_code' => $prefix.'-EMP-'.$suffix,
            'display_name' => 'مسئول آزمون چرخه',
            'is_active' => true,
        ]);
        $workflow = Workflow::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'گردش آزمون چرخه '.$prefix,
            'code' => $prefix.'-WF-'.$suffix,
            'process_type' => 'custom',
            'is_active' => false,
            'is_default' => false,
            'version' => 1,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);
        WorkflowStep::withoutGlobalScopes()->create([
            'workflow_id' => $workflow->id,
            'name' => 'تأیید مسئول آزمون',
            'code' => 'APPROVE-'.$suffix,
            'step_type' => 'approval',
            'approver_type' => 'employee',
            'approver_reference_id' => $employee->id,
            'sort_order' => 10,
            'is_required' => true,
            'is_active' => true,
            'rejection_action' => 'terminate',
        ]);

        return [$workflow->fresh(['steps']), $actor, $employee];
    }
}
