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
use App\Models\WorkflowStep;
use App\Services\WorkflowGraphDesignerService;
use App\Services\WorkflowInstanceGraphService;
use App\Services\WorkflowRuntimeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * شاخهٔ کارتابل از همین مسیر PATCH ساخته می‌شود؛ این تست‌ها کل زنجیرهٔ
 * «ویرایش یال بوم ← انتخاب در صفحهٔ تأیید ← advance» را می‌بندند.
 */
final class WorkflowGraphEdgeEndpointTest extends TestCase
{
    use DatabaseTransactions;


    public function test_an_empty_transition_key_is_saved_as_the_default_path(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $nodeA = $this->node($workflow, 'step-a', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', $steps['b']->id);

        $edge = $this->connect($workflow, $nodeA, $nodeB);

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $edge->id]),
                ['transition_key' => '', 'label' => '   ']
            )
            ->assertOk()
            ->assertJson(['ok' => true, 'transition_key' => 'default']);

        self::assertSame('default', $edge->fresh()->transition_key);
        self::assertNull($edge->fresh()->label);

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $edge->id]),
                ['transition_key' => 'rework', 'label' => 'ارجاع به کارشناس']
            )
            ->assertOk()
            ->assertJson(['ok' => true, 'transition_key' => 'rework']);

        self::assertSame('rework', $edge->fresh()->transition_key);
        self::assertSame('ارجاع به کارشناس', $edge->fresh()->label);
    }


    public function test_a_duplicate_branch_key_from_the_same_node_is_refused(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $nodeA = $this->node($workflow, 'step-a', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', $steps['b']->id);
        $nodeC = $this->node($workflow, 'step-c', $steps['c']->id);

        $branch = $this->connect($workflow, $nodeA, $nodeB);
        /* یال دوم از همان گره با کلید شاخه ساخته می‌شود، نه default دومی. */
        $otherBranch = $this->connect($workflow, $nodeA, $nodeC);

        self::assertSame('default', $branch->fresh()->transition_key);
        self::assertSame('branch-1', $otherBranch->fresh()->transition_key);

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $branch->id]),
                ['transition_key' => 'rework']
            )
            ->assertOk();

        /*
         * کلید شاخه باید برای خروجی‌های همان گره یکتا باشد؛ وگرنه advance
         * بر اساس sort_order یکی را برمی‌دارد و انتخاب کاربر بی‌اثر می‌شود.
         */

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $otherBranch->id]),
                ['transition_key' => 'rework']
            )
            ->assertStatus(422)
            ->assertJsonValidationErrors('transition_key');

        self::assertSame('branch-1', $otherBranch->fresh()->transition_key);

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $otherBranch->id]),
                ['transition_key' => 'شاخه فارسی']
            )
            ->assertStatus(422)
            ->assertJsonValidationErrors('transition_key');

        self::assertSame('branch-1', $otherBranch->fresh()->transition_key);
    }


    public function test_a_branch_without_a_label_gets_a_persian_label_in_the_approval_card(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $start = $this->node($workflow, 'start', null, 'start');
        $nodeA = $this->node($workflow, 'step-a', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', $steps['b']->id);
        $end = $this->node($workflow, 'end', null, 'end');

        $this->connect($workflow, $start, $nodeA);
        $this->connect($workflow, $nodeA, $end);
        $this->connect($workflow, $nodeB, $end);
        $branch = $this->connect($workflow, $nodeA, $nodeB);

        /* فقط کلید شاخه؛ برچسب خالی می‌ماند. */
        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $branch->id]),
                ['transition_key' => 'rework', 'label' => '']
            )
            ->assertOk();

        $instance = app(WorkflowRuntimeService::class)->start($workflow, $employee, $actor);
        $stepA = $instance->steps->firstWhere('workflow_step_id', $steps['a']->id);

        self::assertSame(
            [['key' => 'rework', 'label' => 'شاخهٔ 1']],
            app(WorkflowInstanceGraphService::class)->transitionOptions($instance, $stepA)
        );

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.show', $stepA))
            ->assertOk()
            ->assertSee('شاخهٔ 1')
            ->assertDontSee('rework</option>', false);
    }


    public function test_a_branch_created_through_the_endpoint_is_selectable_in_the_approval_card(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $start = $this->node($workflow, 'start', null, 'start');
        $nodeA = $this->node($workflow, 'step-a', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', $steps['b']->id);
        $end = $this->node($workflow, 'end', null, 'end');

        /* مسیر پیش‌فرض A را مستقیم به پایان می‌برد؛ شاخه به B می‌رود. */

        $this->connect($workflow, $start, $nodeA);
        $this->connect($workflow, $nodeA, $end);
        $this->connect($workflow, $nodeB, $end);
        $branch = $this->connect($workflow, $nodeA, $nodeB);

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $branch->id]),
                ['transition_key' => 'rework', 'label' => 'ارجاع به کارشناس']
            )
            ->assertOk();

        $instance = app(WorkflowRuntimeService::class)->start($workflow, $employee, $actor);
        $stepA = $instance->steps->firstWhere('workflow_step_id', $steps['a']->id);

        self::assertSame(
            [['key' => 'rework', 'label' => 'ارجاع به کارشناس']],
            app(WorkflowInstanceGraphService::class)->transitionOptions($instance, $stepA)
        );

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.show', $stepA))
            ->assertOk()
            ->assertSee('name="transition_key"', false)
            ->assertSee('ارجاع به کارشناس');

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('approvals.act', $stepA), [
                'action' => 'approve',
                'transition_key' => 'rework',
            ])
            ->assertRedirect(route('approvals.index'));

        $instance = $instance->fresh(['steps']);
        $stepB = $instance->steps->firstWhere('workflow_step_id', $steps['b']->id);

        self::assertSame((int) $stepB->id, (int) $instance->current_step_id);
        self::assertSame('pending', $stepB->status);
    }


    /**
     * شرط یال باید از همین فرم بوم ذخیره شود؛ پیش از این فقط با JSON مستقیم
     * در دیتابیس قابل تعریف بود و استودیو راهی برای نوشتنش نداشت.
     */
    public function test_edge_conditions_are_saved_and_cleared_through_the_endpoint(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $nodeA = $this->node($workflow, 'step-a', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', $steps['b']->id);

        $edge = $this->connect($workflow, $nodeA, $nodeB);

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $edge->id]),
                [
                    'transition_key' => 'big_amount',
                    'conditions' => [
                        'field' => 'amount',
                        'operator' => 'greater_than',
                        'value' => '1000',
                    ],
                ]
            )
            ->assertOk()
            ->assertJsonPath('conditions.field', 'amount')
            ->assertJsonPath('conditions.operator', 'greater_than')
            ->assertJsonPath('conditions.value', '1000');

        self::assertSame(
            ['field' => 'amount', 'operator' => 'greater_than', 'value' => '1000'],
            $edge->fresh()->conditions
        );

        /* خالی‌گذاشتن فیلد شرط در همان فرم، یال را دوباره بدون شرط می‌کند. */
        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $edge->id]),
                [
                    'transition_key' => 'big_amount',
                    'conditions' => ['field' => '', 'operator' => 'equals', 'value' => ''],
                ]
            )
            ->assertOk();

        self::assertNull($edge->fresh()->conditions);
        self::assertSame('big_amount', $edge->fresh()->transition_key);
    }


    public function test_several_and_conditions_on_one_edge_are_saved_through_the_endpoint(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $nodeA = $this->node($workflow, 'step-a', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', $steps['b']->id);

        $edge = $this->connect($workflow, $nodeA, $nodeB);

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $edge->id]),
                [
                    'transition_key' => 'big_central',
                    'conditions' => [
                        'all' => [
                            ['field' => 'amount', 'operator' => 'greater_than', 'value' => '1000'],
                            ['field' => 'warehouse', 'operator' => 'equals', 'value' => ' central '],
                        ],
                    ],
                ]
            )
            ->assertOk()
            ->assertJsonPath('conditions.all.1.field', 'warehouse');

        self::assertSame(
            ['all' => [
                ['field' => 'amount', 'operator' => 'greater_than', 'value' => '1000'],
                ['field' => 'warehouse', 'operator' => 'equals', 'value' => 'central'],
            ]],
            $edge->fresh()->conditions
        );

        /* ردیفی که فیلدش خالی است نوشته نمی‌شود؛ اگر یک ردیف بماند، شرط تک‌قاعده می‌شود. */
        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $edge->id]),
                [
                    'transition_key' => 'big_central',
                    'conditions' => [
                        'all' => [
                            ['field' => 'warehouse', 'operator' => 'equals', 'value' => 'central'],
                            ['field' => '', 'operator' => 'equals', 'value' => ''],
                        ],
                    ],
                ]
            )
            ->assertOk();

        self::assertSame(
            ['field' => 'warehouse', 'operator' => 'equals', 'value' => 'central'],
            $edge->fresh()->conditions
        );

        /* عملگر بدون مقدار نباید بی‌صدا ذخیره شود. */
        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $edge->id]),
                ['conditions' => ['all' => [['field' => 'amount', 'operator' => 'greater_than', 'value' => '']]]]
            )
            ->assertStatus(422);

        self::assertSame('big_central', $edge->fresh()->transition_key);
    }


    /**
     * ویرایش برچسب یا کلید شاخه از کلاینتی که کلید conditions را نمی‌فرستد
     * نباید شرط ذخیره‌شده را بی‌صدا پاک کند؛ پاک‌کردن فقط با null صریح است.
     */
    public function test_a_patch_without_conditions_keeps_the_saved_condition(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $nodeA = $this->node($workflow, 'step-a', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', $steps['b']->id);

        $edge = $this->connect($workflow, $nodeA, $nodeB);

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $edge->id]),
                [
                    'transition_key' => 'big_amount',
                    'conditions' => [
                        'field' => 'amount',
                        'operator' => 'greater_than',
                        'value' => '1000',
                    ],
                ]
            )
            ->assertOk();

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $edge->id]),
                ['transition_key' => 'big_amount', 'label' => 'مبلغ بالا']
            )
            ->assertOk();

        self::assertSame('مبلغ بالا', $edge->fresh()->label);
        self::assertSame(
            ['field' => 'amount', 'operator' => 'greater_than', 'value' => '1000'],
            $edge->fresh()->conditions
        );

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $edge->id]),
                ['transition_key' => 'big_amount', 'conditions' => null]
            )
            ->assertOk();

        self::assertNull($edge->fresh()->conditions);
    }


    public function test_an_unknown_condition_operator_is_refused(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $nodeA = $this->node($workflow, 'step-a', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', $steps['b']->id);

        $edge = $this->connect($workflow, $nodeA, $nodeB);

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $edge->id]),
                [
                    'transition_key' => 'big_amount',
                    'conditions' => ['field' => 'amount', 'operator' => 'like', 'value' => 'x'],
                ]
            )
            ->assertStatus(422)
            ->assertJsonValidationErrors('conditions.operator');

        self::assertNull($edge->fresh()->conditions);
    }


    /**
     * شرطی که از پنل بوم ذخیره می‌شود باید همان مسیر خودکار را تعیین کند؛
     * تست فقط تا ذخیره نمی‌رود و نتیجه را در پیمایش درخواست می‌بیند.
     */
    public function test_a_condition_saved_from_the_canvas_drives_the_automatic_branch(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $start = $this->node($workflow, 'start', null, 'start');
        $nodeA = $this->node($workflow, 'step-a', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', $steps['b']->id);
        $end = $this->node($workflow, 'end', null, 'end');

        $this->connect($workflow, $start, $nodeA);
        $this->connect($workflow, $nodeA, $end);
        $branch = $this->connect($workflow, $nodeA, $nodeB);
        $this->connect($workflow, $nodeB, $end);

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patchJson(
                route('workflows.graph.edges.update', [$workflow, $branch->id]),
                [
                    'transition_key' => 'big_amount',
                    'label' => 'مبلغ بالا',
                    'conditions' => [
                        'field' => 'amount',
                        'operator' => 'greater_than',
                        'value' => '1000',
                    ],
                ]
            )
            ->assertOk();

        $instance = app(WorkflowRuntimeService::class)->start(
            $workflow,
            $employee,
            $actor,
            context: ['amount' => 5000]
        );

        $stepA = $instance->steps->firstWhere('workflow_step_id', $steps['a']->id);
        self::assertSame((int) $stepA->id, (int) $instance->current_step_id);

        $instance = app(WorkflowRuntimeService::class)->approve($instance, $employee, $actor);

        $stepB = $instance->steps->firstWhere('workflow_step_id', $steps['b']->id);
        self::assertSame((int) $stepB->id, (int) $instance->current_step_id);
        self::assertSame('pending', $stepB->status);
    }


    /**
     * @return array{0: Workflow, 1: User, 2: Employee, 3: array{a: WorkflowStep, b: WorkflowStep, c: WorkflowStep}}
     */
    private function fixture(): array
    {
        $suffix = Str::upper(Str::random(8));

        $company = Company::withoutGlobalScopes()->create([
            'name' => 'شرکت آزمون یال بوم '.$suffix,
            'code' => 'EDGE-'.$suffix,
            'max_users' => 10,
            'max_assets' => 100,
            'plan' => 'demo',
            'status' => 'demo',
        ]);

        $role = Role::create([
            'company_id' => $company->id,
            'name' => 'edge_role_'.strtolower($suffix),
            'display_name' => 'نقش آزمون یال بوم',
            'is_active' => true,
            'is_system' => false,
        ]);

        foreach (['workflows.edit', 'approvals.view', 'approvals.act'] as $permissionName) {
            $permission = Permission::updateOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => $permissionName,
                    'is_active' => true,
                ]
            );

            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $actor = User::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'طراح آزمون یال '.$suffix,
            'username' => 'edge-'.strtolower($suffix),
            'email' => 'edge-'.strtolower($suffix).'@example.test',
            'password' => bcrypt('test-password'),
            'role_id' => $role->id,
            'is_active' => true,
            'is_super_admin' => false,
        ]);

        $employee = Employee::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'user_id' => $actor->id,
            'personnel_code' => 'EDGE-'.$suffix,
            'display_name' => 'تأییدکنندهٔ آزمون یال',
            'is_active' => true,
        ]);

        $workflow = Workflow::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'گردش آزمون یال بوم '.$suffix,
            'code' => 'EDGE-WF-'.$suffix,
            'process_type' => 'custom',
            'is_active' => true,
            'is_default' => false,
            'version' => 1,
        ]);

        $steps = [];

        foreach (['a' => 10, 'b' => 20, 'c' => 30] as $key => $sortOrder) {
            $steps[$key] = WorkflowStep::withoutGlobalScopes()->create([
                'workflow_id' => $workflow->id,
                'name' => 'مرحلهٔ '.strtoupper($key),
                'code' => 'EDGE-'.strtoupper($key),
                'step_type' => 'approval',
                'approver_type' => 'employee',
                'approver_reference_id' => $employee->id,
                'sort_order' => $sortOrder,
                'is_required' => true,
                'is_active' => true,
                'rejection_action' => 'terminate',
            ]);
        }

        return [$workflow->fresh(), $actor, $employee, $steps];
    }


    private function node(
        Workflow $workflow,
        string $key,
        ?int $stepId,
        string $type = 'approval'
    ): WorkflowGraphNode {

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


    private function connect(
        Workflow $workflow,
        WorkflowGraphNode $source,
        WorkflowGraphNode $target
    ): WorkflowGraphEdge {

        return app(WorkflowGraphDesignerService::class)->connectNodes(
            $workflow,
            $source->id,
            $target->id
        );
    }
}
