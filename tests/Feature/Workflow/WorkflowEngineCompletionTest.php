<?php

declare(strict_types=1);

namespace Tests\Feature\Workflow;

use App\Http\Controllers\WorkflowController;
use App\Models\Company;
use App\Models\Employee;
use App\Models\InventoryRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Models\WarehouseSiteAccess;
use App\Models\Workflow;
use App\Models\WorkflowGraphEdge;
use App\Models\WorkflowGraphNode;
use App\Models\WorkflowInstance;
use App\Models\WorkflowInstanceNode;
use App\Models\WorkflowInstanceStep;
use App\Models\WorkflowStep;
use App\Models\WorkflowStepAction;
use App\Services\AuditLogService;
use App\Services\WorkflowDueReminderService;
use App\Services\WorkflowGraphDesignerService;
use App\Services\WorkflowReadinessService;
use App\Services\WorkflowRuntimeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * تکمیل موتور گردش‌کار: یادآوری مهلت، انتشار گراف، گره اتصال و اولویت انبار.
 */
final class WorkflowEngineCompletionTest extends TestCase
{
    use DatabaseTransactions;


    public function test_overdue_step_gets_one_reminder_and_one_escalation(): void
    {
        [$company, $actor, $employee] = $this->actors('SLA');
        $workflow = $this->workflow($company, 'SLA');

        $step = $this->step($workflow, 'STEP-1', 10, 'approval', 'employee', $employee->id, [
            'due_hours' => 2,
        ]);

        $runtime = app(WorkflowRuntimeService::class);
        $instance = $runtime->start($workflow->fresh(), $employee, $actor);
        $future = $runtime->start($workflow->fresh(), $employee, $actor);

        $overdueStep = $instance->steps->firstOrFail();
        $futureStep = $future->steps->firstOrFail();

        /* یک مرحلهٔ دیگر با مهلت آینده نباید یادآوری بگیرد. */
        self::assertTrue($futureStep->due_at->isFuture());

        $overdueStep->update(['due_at' => now()->subHour()]);

        $service = app(WorkflowDueReminderService::class);

        self::assertSame(['reminded' => 1, 'escalated' => 0], $service->run());
        self::assertNotNull($overdueStep->fresh()->reminded_at);
        self::assertNull($overdueStep->fresh()->escalated_at);
        self::assertNull($futureStep->fresh()->reminded_at);

        /* اجرای دوباره در همان وضعیت نباید رویداد تکراری بسازد. */
        self::assertSame(['reminded' => 0, 'escalated' => 0], $service->run());
        self::assertSame(1, $this->actionCount($overdueStep, 'sla_reminder'));

        /* بعد از یک دورهٔ کامل دیگر (۲ ساعت) تشدید ثبت می‌شود. */
        $overdueStep->update(['due_at' => now()->subDays(2)]);

        self::assertSame(['reminded' => 0, 'escalated' => 1], $service->run());
        self::assertNotNull($overdueStep->fresh()->escalated_at);
        self::assertSame(1, $this->actionCount($overdueStep, 'sla_reminder'));
        self::assertSame(1, $this->actionCount($overdueStep, 'sla_escalated'));

        self::assertSame(['reminded' => 0, 'escalated' => 0], $service->run());
        self::assertSame(0, $this->actionCount($futureStep, 'sla_reminder'));
    }


    public function test_publish_records_publication_and_refuses_an_unready_graph(): void
    {
        [$company, $actor, $employee] = $this->actors('PUB');
        $workflow = $this->workflow($company, 'PUB', false);
        $this->step($workflow, 'STEP-1', 10, 'approval', 'employee', $employee->id);

        $start = $this->node($workflow, 'start', 'start', null);
        $stepNode = $this->node($workflow, 'step-1', 'approval', $workflow->steps()->firstOrFail()->id);
        $end = $this->node($workflow, 'end', 'end', null);
        $this->edge($workflow, $start, $stepNode, 10);
        $this->edge($workflow, $stepNode, $end, 20);

        $designer = app(WorkflowGraphDesignerService::class);
        $designer->saveLayout($workflow, [['id' => $start->id, 'x' => 120, 'y' => 140]]);
        self::assertSame(1, (int) $workflow->fresh()->graph_revision);

        $this->publish($workflow, $actor);

        $published = $workflow->fresh();
        self::assertTrue($published->is_active);
        self::assertSame('graph', $published->designer_mode);
        self::assertNotNull($published->published_at);
        self::assertSame((int) $actor->id, (int) $published->published_by);

        /* گره تصمیم با یک خروجی نباید منتشر شود. */
        $bad = $this->workflow($company, 'BAD', false);
        $badStep = $this->step($bad, 'DECIDE-1', 10, 'approval', 'employee', $employee->id);
        $badStart = $this->node($bad, 'start', 'start', null);
        $decision = $this->node($bad, 'decision', 'decision', $badStep->id);
        $badEnd = $this->node($bad, 'end', 'end', null);
        $this->edge($bad, $badStart, $decision, 10);
        $this->edge($bad, $decision, $badEnd, 20);

        $validation = $designer->validate($bad);
        self::assertFalse($validation['ready']);
        self::assertNotEmpty($validation['blockers']);

        try {
            $this->publish($bad, $actor);
            self::fail('انتشار بوم ناقص باید رد شود.');
        } catch (ValidationException $exception) {
            self::assertStringContainsString('بوم طراحی', (string) collect($exception->errors())->flatten()->first());
        }

        self::assertFalse($bad->fresh()->is_active);
        self::assertNull($bad->fresh()->published_at);
    }


    public function test_join_node_is_snapshotted_and_the_chosen_branch_passes_through_it(): void
    {
        [$company, $actor, $employee] = $this->actors('JOIN');
        $workflow = $this->workflow($company, 'JOIN');
        $stepA = $this->step($workflow, 'A', 10, 'approval', 'employee', $employee->id);
        $stepB = $this->step($workflow, 'B', 20, 'approval', 'employee', $employee->id);
        $stepC = $this->step($workflow, 'C', 30, 'approval', 'employee', $employee->id);

        $start = $this->node($workflow, 'start', 'start', null);
        $nodeA = $this->node($workflow, 'step-a', 'approval', $stepA->id);
        $nodeB = $this->node($workflow, 'step-b', 'approval', $stepB->id);
        $join = WorkflowGraphNode::query()->create([
            'workflow_id' => $workflow->id,
            'workflow_step_id' => null,
            'node_key' => 'join',
            'node_type' => 'join',
            'label' => 'اتصال مسیرها',
            'position_x' => 500,
            'position_y' => 100,
            'configuration' => ['join_policy' => 'all'],
            'is_active' => true,
        ]);
        $nodeC = $this->node($workflow, 'step-c', 'approval', $stepC->id);
        $end = $this->node($workflow, 'end', 'end', null);

        $this->edge($workflow, $start, $nodeA, 10);
        $this->edge($workflow, $nodeA, $join, 20);
        $this->edge($workflow, $nodeA, $nodeB, 30, 'extra');
        $this->edge($workflow, $nodeB, $join, 40);
        $this->edge($workflow, $join, $nodeC, 50);
        $this->edge($workflow, $nodeC, $end, 60);

        $designer = app(WorkflowGraphDesignerService::class);
        self::assertTrue($designer->validate($workflow->fresh())['ready']);

        $runtime = app(WorkflowRuntimeService::class);
        $instance = $runtime->start($workflow->fresh(), $employee, $actor);
        $instance = $runtime->approve($instance, $employee, $actor);

        $instanceNodeJoin = WorkflowInstanceNode::query()
            ->where('workflow_instance_id', $instance->id)
            ->where('node_type', 'join')
            ->firstOrFail();

        self::assertSame('all', $instanceNodeJoin->configuration['join_policy']);
        self::assertSame(
            (int) $instance->steps->firstWhere('workflow_step_id', $stepC->id)->id,
            (int) $instance->current_step_id
        );
        self::assertSame(
            'skipped',
            $instance->steps->firstWhere('workflow_step_id', $stepB->id)->status
        );
    }


    public function test_warehouse_priority_can_prefer_the_warehouse_manager(): void
    {
        [$company, $actor, $requesterEmployee] = $this->actors('WH');
        $site = Site::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'سایت آزمون انبار',
            'code' => 'SITE-WH-'.Str::upper(Str::random(6)),
            'type' => 'warehouse',
            'is_active' => true,
        ]);

        $managerRole = $this->role($company, 'warehouse_manager');
        $supervisorRole = $this->role($company, 'warehouse_supervisor');
        $supervisor = $this->user($company, $supervisorRole, 'supervisor');
        $manager = $this->user($company, $managerRole, 'manager');

        /* ردیف دسترسی سرپرست عمداً اول ساخته می‌شود تا رفتار قبلی «اولین ردیف» را نشان دهد. */
        WarehouseSiteAccess::query()->create([
            'company_id' => $company->id,
            'site_id' => $site->id,
            'user_id' => $supervisor->id,
            'can_view' => true,
            'can_issue' => true,
        ]);
        WarehouseSiteAccess::query()->create([
            'company_id' => $company->id,
            'site_id' => $site->id,
            'user_id' => $manager->id,
            'can_view' => true,
            'can_issue' => true,
        ]);

        $runtime = app(WorkflowRuntimeService::class);

        $firstActive = $this->warehouseWorkflow($company, $requesterEmployee, 'first_active');
        $instance = $runtime->start(
            $firstActive,
            $requesterEmployee,
            $actor,
            InventoryRequest::class,
            $this->inventoryRequest($company, $site, $actor, $requesterEmployee)->id
        );

        self::assertSame(
            (int) $supervisor->id,
            (int) $instance->steps->firstOrFail()->resolved_user_id
        );

        $managerFirst = $this->warehouseWorkflow($company, $requesterEmployee, 'manager_first');
        $instance = $runtime->start(
            $managerFirst,
            $requesterEmployee,
            $actor,
            InventoryRequest::class,
            $this->inventoryRequest($company, $site, $actor, $requesterEmployee)->id
        );

        self::assertSame(
            (int) $manager->id,
            (int) $instance->steps->firstOrFail()->resolved_user_id
        );
    }


    private function warehouseWorkflow(Company $company, Employee $requesterEmployee, string $priority): Workflow
    {
        $workflow = $this->workflow($company, 'WH-'.$priority);
        $this->step($workflow, 'WAREHOUSE', 10, 'approval', 'warehouse_manager', null, [
            'warehouse_priority' => $priority,
        ]);

        return $workflow->fresh();
    }


    private function inventoryRequest(Company $company, Site $site, User $actor, Employee $requesterEmployee): InventoryRequest
    {
        return InventoryRequest::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'request_number' => 'INV-'.Str::upper(Str::random(8)),
            'requester_employee_id' => $requesterEmployee->id,
            'requester_user_id' => $actor->id,
            'site_id' => $site->id,
            'status' => 'in_approval',
        ]);
    }


    private function publish(Workflow $workflow, User $actor): void
    {
        $request = Request::create('/workflows/'.$workflow->id.'/publish', 'POST');
        $request->setUserResolver(static fn () => $actor);

        app(WorkflowController::class)->publish(
            $request,
            $workflow,
            app(AuditLogService::class),
            app(WorkflowReadinessService::class)
        );
    }


    private function actionCount(WorkflowInstanceStep $step, string $action): int
    {
        return WorkflowStepAction::query()
            ->where('workflow_instance_step_id', $step->id)
            ->where('action', $action)
            ->count();
    }


    /** @return array{0: Company, 1: User, 2: Employee} */
    private function actors(string $prefix): array
    {
        $suffix = Str::upper(Str::random(8));

        $company = Company::withoutGlobalScopes()->create([
            'name' => 'شرکت آزمون '.$prefix.' '.$suffix,
            'code' => $prefix.'-'.$suffix,
            'status' => 'active',
        ]);

        $role = $this->role($company, 'workflow_audit_'.strtolower($suffix));
        $actor = $this->user($company, $role, strtolower($prefix), $suffix);
        $employee = Employee::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'user_id' => $actor->id,
            'personnel_code' => $prefix.'-'.$suffix,
            'display_name' => 'کارمند آزمون '.$prefix,
            'is_active' => true,
        ]);

        return [$company, $actor, $employee];
    }


    private function role(Company $company, string $name): Role
    {
        $role = Role::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => $name,
            'display_name' => $name,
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

        return $role;
    }


    private function user(Company $company, Role $role, string $kind, ?string $suffix = null): User
    {
        $suffix ??= Str::lower(Str::random(8));

        return User::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'کاربر '.$kind.' '.$suffix,
            'username' => $kind.'-'.$suffix,
            'email' => $kind.'-'.$suffix.'@example.test',
            'password' => bcrypt('test-password'),
            'role_id' => $role->id,
            'is_active' => true,
            'is_super_admin' => false,
        ]);
    }


    private function workflow(Company $company, string $prefix, bool $active = true): Workflow
    {
        $suffix = Str::upper(Str::random(8));

        return Workflow::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'گردش آزمون '.$prefix.' '.$suffix,
            'code' => $prefix.'-'.$suffix,
            'process_type' => 'custom',
            'is_active' => $active,
            'is_default' => false,
            'version' => 1,
        ]);
    }


    /** @param array<string, mixed> $settings */
    private function step(
        Workflow $workflow,
        string $code,
        int $sortOrder,
        string $type,
        string $approverType,
        ?int $referenceId,
        array $settings = []
    ): WorkflowStep {
        return WorkflowStep::withoutGlobalScopes()->create([
            'workflow_id' => $workflow->id,
            'name' => 'مرحلهٔ '.$code,
            'code' => $code,
            'step_type' => $type,
            'approver_type' => $approverType,
            'approver_reference_id' => $referenceId,
            'sort_order' => $sortOrder,
            'is_required' => true,
            'is_active' => true,
            'rejection_action' => 'terminate',
            'due_hours' => $settings['due_hours'] ?? null,
            'settings' => $settings,
        ]);
    }


    private function node(Workflow $workflow, string $key, string $type, ?int $stepId): WorkflowGraphNode
    {
        return WorkflowGraphNode::query()->create([
            'workflow_id' => $workflow->id,
            'workflow_step_id' => $stepId,
            'node_key' => $key,
            'node_type' => $type,
            'label' => $key,
            'position_x' => 100,
            'position_y' => 100,
            'is_active' => true,
        ]);
    }


    private function edge(
        Workflow $workflow,
        WorkflowGraphNode $source,
        WorkflowGraphNode $target,
        int $sortOrder,
        string $transitionKey = 'default'
    ): void {
        WorkflowGraphEdge::query()->create([
            'workflow_id' => $workflow->id,
            'source_node_id' => $source->id,
            'target_node_id' => $target->id,
            'transition_key' => $transitionKey,
            'sort_order' => $sortOrder,
            'is_active' => true,
        ]);
    }
}
