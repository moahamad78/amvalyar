<?php

declare(strict_types=1);

namespace Tests\Feature\Workflow;

use App\Http\Controllers\WorkflowController;
use App\Models\AssetMovementRequest;
use App\Models\Company;
use App\Models\Employee;
use App\Models\InventoryRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowInstance;
use App\Models\WorkflowInstanceBranch;
use App\Models\WorkflowStep;
use App\Services\AuditLogService;
use App\Services\TaskCenterService;
use App\Services\WorkflowRuntimeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The task center is the first page an approver opens. Its links must land on
 * a cartable that accepts the step, and it must show every branch the
 * specialist controller accepts.
 */
final class TaskCenterNavigationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_asset_manager_step_links_non_inventory_requests_to_the_general_cartable(): void
    {
        $fixture = $this->fixture();
        $assetManager = $fixture['approver'];

        $movementInstance = app(WorkflowRuntimeService::class)->start(
            $fixture['workflow'],
            $fixture['requesterEmployee'],
            $fixture['requester'],
            AssetMovementRequest::class,
            1
        );
        $movementStep = $movementInstance->steps()->firstOrFail();

        $task = $this->taskForStep($assetManager, $movementStep->id);

        self::assertSame('approvals.show', $task['route']);
        self::assertSame('approval', $task['workspace']);

        $inventoryInstance = app(WorkflowRuntimeService::class)->start(
            $fixture['workflow'],
            $fixture['requesterEmployee'],
            $fixture['requester'],
            InventoryRequest::class,
            2
        );
        $inventoryStep = $inventoryInstance->steps()->firstOrFail();

        $task = $this->taskForStep($assetManager, $inventoryStep->id);

        self::assertSame('asset-manager-requests.show', $task['route']);
        self::assertSame('asset_manager', $task['workspace']);
    }

    public function test_role_based_specialist_branch_is_visible_to_every_role_holder_in_the_task_center(): void
    {
        $fixture = $this->fixture(roleBased: true);
        $first = $fixture['approver'];
        $second = $fixture['secondApprover'];
        $outsider = $fixture['outsider'];

        $instance = app(WorkflowRuntimeService::class)->start(
            $fixture['workflow'],
            $fixture['requesterEmployee'],
            $fixture['requester']
        );
        $parentStep = $instance->steps()->firstOrFail();

        $branch = WorkflowInstanceBranch::withoutGlobalScopes()->create([
            'company_id' => $fixture['company']->id,
            'workflow_instance_id' => $instance->id,
            'parent_step_id' => $parentStep->id,
            'branch_key' => 'role-branch',
            'name' => 'بررسی تخصصی نقش‌محور',
            'approver_type' => 'role',
            'approver_reference_id' => $first->role_id,
            'resolved_user_id' => $first->id,
            'status' => 'pending',
            'is_required' => true,
            'sort_order' => 10,
            'activated_at' => now(),
        ]);

        $firstTask = $this->taskForBranch($first, $branch->id);
        $secondTask = $this->taskForBranch($second, $branch->id);

        self::assertNotNull($firstTask);
        self::assertNotNull($secondTask);
        self::assertSame('specialist-approvals.show', $secondTask['route']);
        self::assertNull($this->taskForBranch($outsider, $branch->id));
    }

    public function test_default_or_running_workflow_cannot_be_deleted(): void
    {
        $fixture = $this->fixture();
        $superAdmin = User::withoutGlobalScopes()->create([
            'name' => 'مدیر ارشد آزمون',
            'username' => 'super-'.strtolower(Str::random(8)),
            'email' => strtolower(Str::random(8)).'@example.test',
            'password' => bcrypt('test-password'),
            'is_active' => true,
            'is_super_admin' => true,
        ]);

        $default = $this->workflow($fixture['company'], 'DEFAULT', true);
        $response = $this->destroy($superAdmin, $default);

        self::assertSame(route('workflows.index'), $response->getTargetUrl());
        self::assertNotNull($response->getSession()->get('error'));
        self::assertNotNull(Workflow::withoutGlobalScopes()->find($default->id));

        $running = $this->workflow($fixture['company'], 'RUNNING', false);
        app(WorkflowRuntimeService::class)->start(
            $running,
            $fixture['requesterEmployee'],
            $fixture['requester']
        );

        $response = $this->destroy($superAdmin, $running);

        self::assertSame(route('workflows.index'), $response->getTargetUrl());
        self::assertNotNull($response->getSession()->get('error'));
        self::assertNotNull(Workflow::withoutGlobalScopes()->find($running->id));

        $draft = $this->workflow($fixture['company'], 'DRAFT', false);
        $response->getSession()->forget('error');

        $response = $this->destroy($superAdmin, $draft);

        self::assertSame(route('workflows.index'), $response->getTargetUrl());
        self::assertNull($response->getSession()->get('error'));
        self::assertNotNull($response->getSession()->get('success'));
        self::assertNull(Workflow::withoutGlobalScopes()->find($draft->id));
    }

    /** @return array<string, mixed> */
    private function fixture(bool $roleBased = false): array
    {
        $suffix = Str::upper(Str::random(8));
        $company = Company::withoutGlobalScopes()->create([
            'name' => 'شرکت آزمون کارتابل '.$suffix,
            'code' => 'CARTABLE-'.$suffix,
            'status' => 'active',
        ]);
        $role = Role::create([
            'company_id' => $company->id,
            'name' => 'cartable_role_'.strtolower($suffix),
            'display_name' => 'نقش آزمون کارتابل',
            'is_active' => true,
            'is_system' => false,
        ]);

        foreach (['approvals.view', 'approvals.act'] as $permissionName) {
            $permission = Permission::firstOrCreate(
                ['name' => $permissionName],
                ['display_name' => $permissionName, 'is_active' => true]
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $requester = $this->user($company, null, 'requester', $suffix);
        $requesterEmployee = Employee::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'user_id' => $requester->id,
            'personnel_code' => 'REQ-'.$suffix,
            'display_name' => 'درخواست‌کنندهٔ آزمون کارتابل',
            'is_active' => true,
        ]);

        /*
         * The approver is a real user of the company role with approval
         * permissions; otherwise the cartable and task center reject them.
         */
        $approverRole = $role;
        $approver = $this->user($company, $approverRole, 'approver', $suffix);
        $approverEmployee = Employee::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'user_id' => $approver->id,
            'personnel_code' => 'APR-'.$suffix,
            'display_name' => 'تأییدکنندهٔ آزمون کارتابل',
            'is_active' => true,
        ]);
        $secondApprover = $this->user($company, $approverRole, 'second', $suffix);
        $outsider = $this->user($company, null, 'outsider', $suffix);

        $workflow = Workflow::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'گردش آزمون کارتابل '.$suffix,
            'code' => 'CARTABLE-WF-'.$suffix,
            'process_type' => 'custom',
            'is_active' => true,
            'is_default' => false,
            'version' => 1,
        ]);
        WorkflowStep::withoutGlobalScopes()->create([
            'workflow_id' => $workflow->id,
            'name' => 'کنترل سرجمع‌دار اموال',
            'code' => 'ASSET-MANAGER',
            'step_type' => 'approval',
            'approver_type' => $roleBased ? 'role' : 'employee',
            'approver_reference_id' => $roleBased ? $role->id : $approverEmployee->id,
            'sort_order' => 10,
            'is_required' => true,
            'is_active' => true,
            'rejection_action' => 'terminate',
            'settings' => $roleBased ? ['approval_mode' => 'single'] : null,
        ]);

        return [
            'company' => $company,
            'workflow' => $workflow->fresh(),
            'requester' => $requester,
            'requesterEmployee' => $requesterEmployee,
            'approver' => $approver,
            'approverEmployee' => $approverEmployee,
            'secondApprover' => $secondApprover,
            'outsider' => $outsider,
        ];
    }

    private function workflow(Company $company, string $kind, bool $isDefault): Workflow
    {
        $suffix = Str::upper(Str::random(8));
        $workflow = Workflow::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'گردش آزمون حذف '.$kind.' '.$suffix,
            'code' => 'DELETE-'.$kind.'-'.$suffix,
            'process_type' => 'custom',
            'is_active' => true,
            'is_default' => $isDefault,
            'version' => 1,
        ]);
        WorkflowStep::withoutGlobalScopes()->create([
            'workflow_id' => $workflow->id,
            'name' => 'تأیید آزمون',
            'code' => 'APPROVE-'.$suffix,
            'step_type' => 'approval',
            'approver_type' => 'system',
            'sort_order' => 10,
            'is_required' => true,
            'is_active' => true,
            'rejection_action' => 'terminate',
        ]);

        return $workflow->fresh();
    }

    private function destroy(User $actor, Workflow $workflow)
    {
        $request = Request::create('/workflows/'.$workflow->id, 'DELETE');
        $request->setUserResolver(static fn () => $actor);

        return app(WorkflowController::class)->destroy(
            $request,
            $workflow,
            app(AuditLogService::class)
        );
    }

    /** @return array<string, mixed>|null */
    private function taskForStep(User $user, int $stepId): ?array
    {
        request()->attributes->remove('amvalyar.task-center.user.'.$user->id);

        return app(TaskCenterService::class)
            ->tasksFor($user)
            ->firstWhere('step_id', $stepId);
    }

    /** @return array<string, mixed>|null */
    private function taskForBranch(User $user, int $branchId): ?array
    {
        request()->attributes->remove('amvalyar.task-center.user.'.$user->id);

        return app(TaskCenterService::class)
            ->tasksFor($user)
            ->firstWhere('branch_id', $branchId);
    }

    private function user(Company $company, ?Role $role, string $kind, string $suffix): User
    {
        return User::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'کاربر '.$kind.' '.$suffix,
            'username' => strtolower($kind).'-'.strtolower($suffix),
            'email' => strtolower($kind).'-'.strtolower($suffix).'@example.test',
            'password' => bcrypt('test-password'),
            'role_id' => $role?->id,
            'is_active' => true,
            'is_super_admin' => false,
        ]);
    }
}
