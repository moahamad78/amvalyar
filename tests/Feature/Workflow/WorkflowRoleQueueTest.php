<?php

declare(strict_types=1);

namespace Tests\Feature\Workflow;

use App\Http\Middleware\EnsureActiveLoginSession;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowGraphEdge;
use App\Models\WorkflowGraphNode;
use App\Models\WorkflowInstance;
use App\Models\WorkflowInstanceStep;
use App\Models\WorkflowStep;
use App\Services\WorkflowRuntimeService;
use App\Services\WorkflowStepClaimService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * نقش تازه نباید به «اولین کاربر فعال نقش» قفل شود. در حالت صف، همهٔ
 * دارندگان واجد نقش کار را می‌بینند، یکی آن را برمی‌دارد و پس از آن
 * دیگران فقط وضعیت «در دست بررسی» را می‌بینند. حالت «همهٔ نقش» تا
 * امضای همهٔ دارندگان فعال باز می‌ماند.
 */
final class WorkflowRoleQueueTest extends TestCase
{
    use DatabaseTransactions;


    public function test_role_queue_step_is_not_bound_to_the_first_role_user(): void
    {
        [$workflow, $requester, $requesterEmployee, $first, $second] = $this->fixture('role_queue');

        $instance = $this->start($workflow, $requester, $requesterEmployee);

        $step = $instance->steps->firstOrFail();

        self::assertSame('role_queue', $step->approval_mode);
        self::assertNull($step->resolved_user_id);
        self::assertNull($step->resolved_employee_id);
        self::assertNotNull($step->resolved_role_id);
        self::assertSame((int) $first->role_id, (int) $step->resolved_role_id);
        self::assertSame('pending', $step->status);
        self::assertSame('pending', $instance->status);
        self::assertSame((int) $second->role_id, (int) $step->resolved_role_id);
    }


    public function test_role_user_without_approval_permission_cannot_see_or_act_the_step(): void
    {
        [$workflow, $requester, $requesterEmployee, $first] = $this->fixture('role_queue');

        $instance = $this->start($workflow, $requester, $requesterEmployee);
        $step = $instance->steps->firstOrFail();

        $actPermissionId = Permission::query()
            ->where('name', 'approvals.act')
            ->value('id');

        Role::withoutGlobalScopes()
            ->findOrFail($first->role_id)
            ->permissions()
            ->detach($actPermissionId);

        $this->actingAs($first->fresh())
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.index'))
            ->assertOk()
            ->assertDontSee($workflow->name);

        $this->actingAs($first->fresh())
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.show', $step))
            ->assertForbidden();

        $this->actingAs($first->fresh())
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('approvals.act', $step), ['action' => 'approve'])
            ->assertForbidden();

        $step->refresh();

        self::assertSame('pending', $step->status);
    }


    public function test_both_role_holders_see_the_queued_step_and_only_one_can_take_it(): void
    {
        [$workflow, $requester, $requesterEmployee, $first, $second] = $this->fixture('role_queue');

        $instance = $this->start($workflow, $requester, $requesterEmployee);
        $step = $instance->steps->firstOrFail();

        $this->actingAs($first)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.index'))
            ->assertOk()
            ->assertSee($workflow->name);

        $this->actingAs($second)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.show', $step))
            ->assertOk();

        $this->actingAs($second)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('approvals.act', $step), ['action' => 'approve'])
            ->assertRedirect(route('approvals.index'));

        $step->refresh();

        self::assertSame('approved', $step->status);
        self::assertSame((int) $second->id, (int) $step->claimed_by_user_id);
        self::assertDatabaseHas('workflow_step_claims', [
            'workflow_instance_step_id' => $step->id,
            'user_id' => $second->id,
        ]);

        $this->actingAs($first)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.show', $step))
            ->assertNotFound();

        $this->actingAs($first)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.index'))
            ->assertOk()
            ->assertDontSee($workflow->name);
    }


    public function test_role_all_step_stays_pending_until_every_active_role_user_signs(): void
    {
        [$workflow, $requester, $requesterEmployee, $first, $second] = $this->fixture('role_all');

        $instance = $this->start($workflow, $requester, $requesterEmployee);
        $step = $instance->steps->firstOrFail();

        $this->actingAs($first)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('approvals.act', $step), ['action' => 'approve'])
            ->assertRedirect(route('approvals.index'));

        $step->refresh();
        $instance->refresh();

        self::assertSame('pending', $step->status);
        self::assertSame('pending', $instance->status);
        self::assertSame((int) $step->id, (int) $instance->current_step_id);
        self::assertDatabaseHas('workflow_step_claims', [
            'workflow_instance_step_id' => $step->id,
            'user_id' => $first->id,
        ]);

        $this->actingAs($first)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.show', $step))
            ->assertNotFound();

        $this->actingAs($second)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.show', $step))
            ->assertOk();

        $this->actingAs($second)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('approvals.act', $step), ['action' => 'approve'])
            ->assertRedirect(route('approvals.index'));

        $step->refresh();
        $instance->refresh();

        self::assertSame('approved', $step->status);
        self::assertSame('completed', $instance->status);
        self::assertNull($instance->current_step_id);
    }


    public function test_single_role_mode_keeps_the_legacy_first_user_assignment(): void
    {
        [$workflow, $requester, $requesterEmployee, $first] = $this->fixture('single');

        $instance = $this->start($workflow, $requester, $requesterEmployee);
        $step = $instance->steps->firstOrFail();

        self::assertSame('single', $step->approval_mode);
        self::assertSame((int) $first->id, (int) $step->resolved_user_id);
        self::assertSame('pending', $step->status);
    }


    public function test_returning_to_a_role_step_starts_a_fresh_round(): void
    {
        [$workflow, $requester, $requesterEmployee, $first, $second] = $this->fixture('role_queue');

        $returningStep = WorkflowStep::withoutGlobalScopes()->create([
            'workflow_id' => $workflow->id,
            'name' => 'رد با بازگشت به مرحله قبل',
            'code' => 'ROLE-RETURN',
            'step_type' => 'approval',
            'approver_type' => 'role',
            'approver_reference_id' => $first->role_id,
            'sort_order' => 20,
            'is_required' => true,
            'is_active' => true,
            'rejection_action' => 'return_previous',
            'settings' => [
                'approval_mode' => 'role_queue',
            ],
        ]);

        $instance = $this->start($workflow, $requester, $requesterEmployee);
        $firstStep = $instance->steps->firstOrFail();

        $runtime = app(WorkflowRuntimeService::class);

        /* اولین دارندهٔ نقش کار را برمی‌دارد و تأیید می‌کند. */
        $instance = $runtime->approve($instance, null, $first);

        self::assertSame('approved', $firstStep->fresh()->status);
        self::assertSame((int) $first->id, (int) $firstStep->fresh()->claimed_by_user_id);
        self::assertSame(
            (int) $instance->steps->firstWhere('workflow_step_id', $returningStep->id)->id,
            (int) $instance->current_step_id
        );

        /* رد مرحلهٔ دوم گردش را به همان مرحلهٔ نقش برمی‌گرداند. */
        $instance = $runtime->reject($instance, null, $second);
        $instance->refresh();
        $firstStep->refresh();

        self::assertSame('pending', $firstStep->status);
        self::assertSame((int) $firstStep->id, (int) $instance->current_step_id);
        self::assertNull($firstStep->claimed_by_user_id);
        self::assertNull($firstStep->claimed_at);

        self::assertSame(
            0,
            \App\Models\WorkflowStepClaim::query()
                ->where('workflow_instance_step_id', $firstStep->id)
                ->whereNull('released_at')
                ->count()
        );

        /* قفل آزاد شده است، پس دارندهٔ دیگر نقش هم کار را می‌بیند. */
        $this->actingAs($second)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.show', $firstStep))
            ->assertOk();
    }


    public function test_role_all_counts_only_members_who_can_actually_approve(): void
    {
        [$workflow, $requester, $requesterEmployee, $first, $second] = $this->fixture('role_all');

        /*
         * نقش مجوز تأیید را از دست می‌دهد؛ تنها عضوی که سوپرادمین است
         * هنوز می‌تواند امضا کند. شمردن عضو بدون مجوز مرحله را برای همیشه
         * باز نگه می‌داشت.
         */

        $first->role->permissions()->detach(
            (int) Permission::query()->where('name', WorkflowStepClaimService::APPROVAL_PERMISSION)->value('id')
        );

        $second->update(['is_super_admin' => true]);

        $first = $first->fresh();
        $second = $second->fresh();

        self::assertFalse($first->hasPermission(WorkflowStepClaimService::APPROVAL_PERMISSION));
        self::assertTrue($second->hasPermission(WorkflowStepClaimService::APPROVAL_PERMISSION));

        $instance = $this->start($workflow, $requester, $requesterEmployee);
        $step = $instance->steps->firstOrFail();
        $claims = app(WorkflowStepClaimService::class);

        self::assertSame([(int) $second->id], $claims->activeRoleUserIds($step));
        self::assertSame(1, $claims->remainingSignatures($step));
        self::assertFalse($claims->allRoleUsersSigned($step));

        /* عضو بدون مجوز به مسیر تأیید هم دسترسی ندارد. */
        $this->actingAs($first)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('approvals.act', $step), ['action' => 'approve'])
            ->assertForbidden();

        /* همان یک عضو مجاز، مرحله را کامل می‌کند. */
        $instance = app(WorkflowRuntimeService::class)->approve($instance, null, $second);

        self::assertSame('approved', $step->fresh()->status);
        self::assertSame('completed', $instance->status);
        self::assertNull($instance->current_step_id);
    }


    public function test_role_all_without_any_valid_approver_does_not_start_a_locked_step(): void
    {
        [$workflow, $requester, $requesterEmployee, $first] = $this->fixture('role_all');

        $first->role->permissions()->detach(
            (int) Permission::query()->where('name', WorkflowStepClaimService::APPROVAL_PERMISSION)->value('id')
        );

        try {

            $this->start($workflow, $requester, $requesterEmployee);

            self::fail('حالت «همهٔ نقش» بدون هیچ تأییدکنندهٔ مجاز نباید شروع شود.');
        } catch (ValidationException $exception) {

            self::assertArrayHasKey('approver_reference_id', $exception->errors());
        }

        self::assertSame(
            0,
            WorkflowInstance::withoutGlobalScopes()
                ->where('workflow_id', $workflow->id)
                ->count()
        );
    }


    public function test_role_all_keeps_the_branch_chosen_by_the_first_signature(): void
    {
        [$workflow, $requester, $requesterEmployee, $first, $second] = $this->fixture('role_all');

        $roleStep = WorkflowStep::withoutGlobalScopes()
            ->where('workflow_id', $workflow->id)
            ->firstOrFail();

        $alternates = $this->branchGraph($workflow, $roleStep, $requesterEmployee);

        $instance = $this->start($workflow, $requester, $requesterEmployee);
        $step = $instance->steps->firstOrFail();

        $this->actingAs($first)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('approvals.act', $step), [
                'action' => 'approve',
                'transition_key' => 'rework',
            ])
            ->assertRedirect(route('approvals.index'));

        $step->refresh();

        self::assertSame('pending', $step->status);
        self::assertSame('rework', $step->outcome_key);
        self::assertSame((int) $step->id, (int) $instance->fresh()->current_step_id);

        /* امضاکنندهٔ بعدی شاخهٔ انتخاب‌شده را قفل‌شده می‌بیند، نه انتخاب‌گر آزاد. */
        $this->actingAs($second)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.show', $step))
            ->assertOk()
            ->assertSee('value="rework"', false)
            ->assertSee('این شاخه توسط یکی از امضاکنندگان قبلی این مرحله انتخاب شده است', false);

        /* امضاکنندهٔ بعدی شاخه‌ای انتخاب نمی‌کند؛ انتخاب قبلی باید بماند. */
        $this->actingAs($second)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('approvals.act', $step), ['action' => 'approve'])
            ->assertRedirect(route('approvals.index'));

        $step->refresh();
        $instance = $instance->fresh(['steps']);

        self::assertSame('approved', $step->status);
        self::assertSame('rework', $step->outcome_key);
        self::assertSame('pending', $instance->status);
        self::assertSame(
            (int) $instance->steps->firstWhere('workflow_step_id', $alternates['rework']->id)->id,
            (int) $instance->current_step_id
        );
    }


    public function test_role_all_refuses_a_later_signature_on_another_branch(): void
    {
        [$workflow, $requester, $requesterEmployee, $first, $second] = $this->fixture('role_all');

        $roleStep = WorkflowStep::withoutGlobalScopes()
            ->where('workflow_id', $workflow->id)
            ->firstOrFail();

        $this->branchGraph($workflow, $roleStep, $requesterEmployee);

        $instance = $this->start($workflow, $requester, $requesterEmployee);
        $step = $instance->steps->firstOrFail();

        $this->actingAs($first)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('approvals.act', $step), [
                'action' => 'approve',
                'transition_key' => 'rework',
            ])
            ->assertRedirect(route('approvals.index'));

        $this->actingAs($second)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->from(route('approvals.show', $step))
            ->post(route('approvals.act', $step), [
                'action' => 'approve',
                'transition_key' => 'hold',
            ])
            ->assertRedirect(route('approvals.show', $step))
            ->assertSessionHasErrors('transition_key');

        $step->refresh();

        self::assertSame('pending', $step->status);
        self::assertSame('rework', $step->outcome_key);
        self::assertSame((int) $step->id, (int) $instance->fresh()->current_step_id);
        self::assertFalse(
            \App\Models\WorkflowStepClaim::query()
                ->where('workflow_instance_step_id', $step->id)
                ->where('user_id', $second->id)
                ->exists()
        );
    }


    /**
     * بوم آزمون با دو شاخهٔ نام‌دار از مرحلهٔ نقش‌محور.
     *
     * @return array{rework: WorkflowStep, hold: WorkflowStep}
     */
    private function branchGraph(
        Workflow $workflow,
        WorkflowStep $roleStep,
        Employee $approver
    ): array {

        $alternates = [];

        foreach (['rework' => 20, 'hold' => 40] as $key => $sortOrder) {

            $alternates[$key] = WorkflowStep::withoutGlobalScopes()->create([
                'workflow_id' => $workflow->id,
                'name' => 'مسیر '.$key,
                'code' => 'ROLE-'.Str::upper($key),
                'step_type' => 'approval',
                'approver_type' => 'employee',
                'approver_reference_id' => $approver->id,
                'sort_order' => $sortOrder,
                'is_required' => true,
                'is_active' => true,
                'rejection_action' => 'terminate',
            ]);
        }

        $node = function (string $key, string $type, ?int $stepId) use ($workflow): WorkflowGraphNode {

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
        };

        $edge = function (
            WorkflowGraphNode $source,
            WorkflowGraphNode $target,
            int $sortOrder,
            string $transitionKey = 'default'
        ) use ($workflow): void {

            WorkflowGraphEdge::query()->create([
                'workflow_id' => $workflow->id,
                'source_node_id' => $source->id,
                'target_node_id' => $target->id,
                'transition_key' => $transitionKey,
                'label' => null,
                'sort_order' => $sortOrder,
                'is_active' => true,
            ]);
        };

        $start = $node('start', 'start', null);
        $roleNode = $node('role-all', 'approval', $roleStep->id);
        $reworkNode = $node('rework', 'approval', $alternates['rework']->id);
        $holdNode = $node('hold', 'approval', $alternates['hold']->id);
        $end = $node('end', 'end', null);

        $edge($start, $roleNode, 10);
        $edge($roleNode, $end, 20);
        $edge($roleNode, $reworkNode, 30, 'rework');
        $edge($roleNode, $holdNode, 35, 'hold');
        $edge($reworkNode, $end, 50);
        $edge($holdNode, $end, 60);

        return $alternates;
    }


    /**
     * @return array{0: Workflow, 1: User, 2: Employee, 3: User, 4: User}
     */
    private function fixture(string $mode): array
    {
        $suffix = Str::upper(Str::random(8));

        $company = Company::withoutGlobalScopes()->create([
            'name' => 'شرکت آزمون صف نقش '.$suffix,
            'code' => 'ROLE-QUEUE-'.$suffix,
            'status' => 'active',
        ]);

        $role = Role::create([
            'company_id' => $company->id,
            'name' => 'audit_role_'.strtolower($suffix),
            'display_name' => 'نقش آزمون صف',
            'is_active' => true,
            'is_system' => false,
        ]);

        foreach (['approvals.view', 'approvals.act'] as $permissionName) {
            $permission = Permission::firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => $permissionName,
                    'is_active' => true,
                ]
            );

            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $first = $this->user($company, $role, 'first', $suffix);
        $second = $this->user($company, $role, 'second', $suffix);

        $requester = $this->user($company, null, 'requester', $suffix);

        $requesterEmployee = Employee::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'user_id' => $requester->id,
            'personnel_code' => 'RQ-'.$suffix,
            'display_name' => 'درخواست‌کنندهٔ آزمون صف نقش',
            'is_active' => true,
        ]);

        $workflow = Workflow::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'گردش آزمون صف نقش '.$mode.' '.$suffix,
            'code' => 'ROLE-QUEUE-'.$mode.'-'.$suffix,
            'process_type' => 'custom',
            'is_active' => true,
            'is_default' => false,
            'version' => 1,
        ]);

        WorkflowStep::withoutGlobalScopes()->create([
            'workflow_id' => $workflow->id,
            'name' => 'تأیید نقش‌محور',
            'code' => 'ROLE-APPROVAL',
            'step_type' => 'approval',
            'approver_type' => 'role',
            'approver_reference_id' => $role->id,
            'sort_order' => 10,
            'is_required' => true,
            'is_active' => true,
            'rejection_action' => 'terminate',
            'settings' => [
                'approval_mode' => $mode,
            ],
        ]);

        return [$workflow->fresh(), $requester, $requesterEmployee, $first, $second];
    }


    private function user(
        Company $company,
        ?Role $role,
        string $kind,
        string $suffix
    ): User {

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


    private function start(
        Workflow $workflow,
        User $requester,
        Employee $requesterEmployee
    ): WorkflowInstance {

        return app(WorkflowRuntimeService::class)->start(
            $workflow,
            $requesterEmployee,
            $requester,
            context: [
                'source' => 'role-queue-test',
            ]
        );
    }
}
