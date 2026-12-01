<?php

declare(strict_types=1);

namespace Tests\Feature\Workflow;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowStep;
use App\Services\WorkflowReadinessService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class WorkflowReadinessServiceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_ready_design_with_an_active_explicit_assignee_can_be_published(): void
    {
        [$workflow, $employee] = $this->workflowWithCompanyUser('READY');

        WorkflowStep::query()->create([
            'workflow_id' => $workflow->id,
            'name' => 'تأیید مسئول اموال',
            'code' => 'ASSET-MANAGER',
            'step_type' => 'approval',
            'approver_type' => 'employee',
            'approver_reference_id' => $employee->id,
            'sort_order' => 10,
            'is_required' => true,
            'is_active' => true,
            'rejection_action' => 'terminate',
        ]);

        $result = app(WorkflowReadinessService::class)->evaluate($workflow->fresh(['steps']));

        self::assertTrue($result['ready']);
        self::assertSame([], $result['blockers']);
    }

    public function test_role_step_without_an_active_assignee_blocks_publication(): void
    {
        [$workflow] = $this->workflowWithCompanyUser('ROLE');
        $role = Role::withoutGlobalScopes()->create([
            'company_id' => $workflow->company_id,
            'name' => 'workflow-empty-role-'.uniqid(),
            'display_name' => 'نقش بدون کاربر',
            'is_active' => true,
            'is_system' => false,
        ]);

        WorkflowStep::query()->create([
            'workflow_id' => $workflow->id,
            'name' => 'تأیید نقش',
            'code' => 'ROLE-APPROVAL',
            'step_type' => 'approval',
            'approver_type' => 'role',
            'approver_reference_id' => $role->id,
            'sort_order' => 10,
            'is_required' => true,
            'is_active' => true,
            'rejection_action' => 'terminate',
        ]);

        $result = app(WorkflowReadinessService::class)->evaluate($workflow->fresh(['steps']));

        self::assertFalse($result['ready']);
        self::assertStringContainsString('جانشین فعال ندارد', $result['blockers'][0]['title']);
    }

    /** @return array{0: Workflow, 1: Employee} */
    private function workflowWithCompanyUser(string $prefix): array
    {
        $company = Company::withoutGlobalScopes()->create([
            'name' => 'شرکت آزمون آمادگی '.$prefix.' '.uniqid(),
            'code' => $prefix.'-'.strtoupper(substr(uniqid(), -6)),
            'is_active' => true,
        ]);
        $user = User::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'کاربر آزمون آمادگی',
            'username' => strtolower($prefix).'-'.uniqid(),
            'email' => strtolower($prefix).'-'.uniqid().'@example.test',
            'password' => bcrypt('secret'),
            'is_active' => true,
        ]);
        $employee = Employee::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'personnel_code' => $prefix.'-EMP',
            'display_name' => 'پرسنل آزمون آمادگی',
            'is_active' => true,
        ]);
        $workflow = Workflow::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'گردش آزمون آمادگی '.$prefix,
            'code' => $prefix.'-WORKFLOW',
            'process_type' => 'custom',
            'is_active' => false,
            'is_default' => false,
            'version' => 1,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        return [$workflow, $employee];
    }
}
