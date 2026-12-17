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
use App\Models\WorkflowInstanceEdge;
use App\Models\WorkflowInstanceNode;
use App\Models\WorkflowInstanceStep;
use App\Models\WorkflowStep;
use App\Services\WorkflowInstanceGraphService;
use App\Services\WorkflowRuntimeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * گردش‌کار قبل از این تغییر فقط sort_order را دنبال می‌کرد. حالا هر درخواست
 * یک snapshot از بوم طراحی می‌گیرد و گام بعدی از یال‌های همان snapshot
 * خوانده می‌شود؛ اگر بومی وجود نداشته باشد، ترتیب خطی قبلی حفظ می‌شود.
 */
final class WorkflowGraphRuntimeTest extends TestCase
{
    use DatabaseTransactions;


    public function test_start_copies_the_designer_graph_and_follows_its_edges(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $start = $this->node($workflow, 'start', 'start', null);
        $nodeA = $this->node($workflow, 'step-a', 'approval', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', 'approval', $steps['b']->id);
        $end = $this->node($workflow, 'end', 'end', null);

        /*
         * ترتیب گراف عمداً با sort_order مخالف است: B (ترتیب ۲۰) قبل از
         * A (ترتیب ۱۰) اجرا می‌شود تا ثابت شود گراف مرجع است، نه ستون ترتیب.
         */
        $this->edge($workflow, $start, $nodeB, 10);
        $this->edge($workflow, $nodeB, $nodeA, 20);
        $this->edge($workflow, $nodeA, $end, 30);

        $instance = $this->start($workflow, $actor, $employee);

        self::assertSame($this->stepId($instance, $steps['b']), (int) $instance->current_step_id);
        self::assertSame(
            4,
            WorkflowInstanceNode::query()
                ->where('workflow_instance_id', $instance->id)
                ->count()
        );

        $instanceNodeB = WorkflowInstanceNode::query()
            ->where('workflow_instance_id', $instance->id)
            ->where('workflow_graph_node_id', $nodeB->id)
            ->firstOrFail();

        $stepB = $instance->steps->firstWhere('workflow_step_id', $steps['b']->id);

        self::assertSame((int) $stepB->id, (int) $instanceNodeB->workflow_instance_step_id);

        $instance = $this->approve($instance, $actor, $employee);

        self::assertSame($this->stepId($instance, $steps['a']), (int) $instance->current_step_id);

        $instance = $this->approve($instance, $actor, $employee);

        self::assertSame('completed', $instance->status);
        self::assertNull($instance->current_step_id);
        self::assertSame(
            'skipped',
            $instance->fresh()->steps->firstWhere('workflow_step_id', $steps['c']->id)->status
        );
    }


    public function test_a_workflow_without_a_saved_graph_keeps_the_linear_order(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $instance = $this->start($workflow, $actor, $employee);

        self::assertSame(
            0,
            WorkflowInstanceNode::query()
                ->where('workflow_instance_id', $instance->id)
                ->count()
        );
        self::assertSame($this->stepId($instance, $steps['a']), (int) $instance->current_step_id);

        $instance = $this->approve($instance, $actor, $employee);
        self::assertSame($this->stepId($instance, $steps['b']), (int) $instance->current_step_id);

        $instance = $this->approve($instance, $actor, $employee);
        self::assertSame($this->stepId($instance, $steps['c']), (int) $instance->current_step_id);

        $instance = $this->approve($instance, $actor, $employee);
        self::assertSame('completed', $instance->status);
    }


    public function test_the_snapshot_is_not_affected_by_later_canvas_edits(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $start = $this->node($workflow, 'start', 'start', null);
        $nodeA = $this->node($workflow, 'step-a', 'approval', $steps['a']->id);
        $end = $this->node($workflow, 'end', 'end', null);

        $this->edge($workflow, $start, $nodeA, 10);
        $this->edge($workflow, $nodeA, $end, 20);

        $instance = $this->start($workflow, $actor, $employee);
        self::assertSame($this->stepId($instance, $steps['a']), (int) $instance->current_step_id);

        /* طراح پس از شروع درخواست، کل بوم را پاک می‌کند. */
        WorkflowGraphEdge::query()
            ->where('workflow_id', $workflow->id)
            ->delete();
        WorkflowGraphNode::query()
            ->where('workflow_id', $workflow->id)
            ->delete();

        $instance = $this->approve($instance, $actor, $employee);

        self::assertSame('completed', $instance->status);
        self::assertNull($instance->current_step_id);
    }


    public function test_a_named_branch_chosen_in_the_approval_form_moves_along_that_edge(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $start = $this->node($workflow, 'start', 'start', null);
        $nodeA = $this->node($workflow, 'step-a', 'approval', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', 'approval', $steps['b']->id);
        $end = $this->node($workflow, 'end', 'end', null);

        /*
         * یال default مستقیم به پایان می‌رود؛ شاخهٔ نام‌دار «rework» کار را
         * به مرحلهٔ B می‌برد. با کلید عمداً مسیر پیش‌فرض عوض می‌شود.
         */

        $this->edge($workflow, $start, $nodeA, 10);
        $this->edge($workflow, $nodeA, $end, 20);
        $this->edge($workflow, $nodeA, $nodeB, 30, 'rework', 'ارجاع به کارشناس');
        $this->edge($workflow, $nodeB, $end, 40);

        $instance = $this->start($workflow, $actor, $employee);
        self::assertSame($this->stepId($instance, $steps['a']), (int) $instance->current_step_id);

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

        self::assertSame($this->stepId($instance, $steps['b']), (int) $instance->current_step_id);

        $instance = $this->approve($instance, $actor, $employee);

        self::assertSame('completed', $instance->status);
    }


    public function test_a_branch_that_the_canvas_does_not_have_is_refused(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $start = $this->node($workflow, 'start', 'start', null);
        $nodeA = $this->node($workflow, 'step-a', 'approval', $steps['a']->id);
        $end = $this->node($workflow, 'end', 'end', null);

        $this->edge($workflow, $start, $nodeA, 10);
        $this->edge($workflow, $nodeA, $end, 20);

        $instance = $this->start($workflow, $actor, $employee);

        try {
            $this->approve($instance, $actor, $employee, 'missing');
            self::fail('شاخهٔ ناموجود در بوم باید خطا بدهد.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('transition_key', $exception->errors());
        }

        $instance = $instance->fresh(['steps']);
        $stepA = $instance->steps->firstWhere('workflow_step_id', $steps['a']->id);

        self::assertSame('pending', $stepA->status);
        self::assertSame($this->stepId($instance, $steps['a']), (int) $instance->current_step_id);
    }


    /**
     * یال شرطی بدون انتخاب دستی، وقتی شرطش با context می‌خواند، خودش مسیر
     * را تعیین می‌کند؛ مسیر default فقط جایگزین است.
     */
    public function test_an_edge_condition_matching_the_request_context_is_taken_automatically(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        [$nodeA, $nodeB] = $this->conditional_graph($workflow, $steps);

        $instance = $this->start($workflow, $actor, $employee, ['amount' => 5000]);

        $instanceEdge = WorkflowInstanceEdge::query()
            ->where('workflow_instance_id', $instance->id)
            ->where('transition_key', 'big_amount')
            ->firstOrFail();

        self::assertSame(
            ['all' => [['field' => 'amount', 'operator' => 'greater_than', 'value' => 1000]]],
            $instanceEdge->conditions
        );

        self::assertSame($this->stepId($instance, $steps['a']), (int) $instance->current_step_id);
        self::assertNotNull($nodeA);
        self::assertNotNull($nodeB);

        $instance = $this->approve($instance, $actor, $employee);

        self::assertSame($this->stepId($instance, $steps['b']), (int) $instance->current_step_id);

        $instance = $this->approve($instance, $actor, $employee);

        self::assertSame('completed', $instance->status);
    }


    /**
     * شرطی که نمی‌خواند یال را کنار می‌گذارد و همان مسیر default قبلی ادامه
     * می‌یابد؛ انتخاب دستی همان شاخه هنوز مقدم است.
     */
    public function test_an_edge_condition_that_does_not_match_falls_back_to_the_default_path(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $this->conditional_graph($workflow, $steps);

        $instance = $this->start($workflow, $actor, $employee, ['amount' => 100]);

        $instance = $this->approve($instance, $actor, $employee);

        self::assertSame('completed', $instance->status);
        self::assertNull($instance->current_step_id);
        self::assertSame(
            'skipped',
            $instance->fresh()->steps->firstWhere('workflow_step_id', $steps['b']->id)->status
        );

        $manual = $this->start($workflow, $actor, $employee, ['amount' => 100]);
        $manual = $this->approve($manual, $actor, $employee, 'big_amount');

        self::assertSame($this->stepId($manual, $steps['b']), (int) $manual->current_step_id);
    }


    /**
     * مرحلهٔ شاخهٔ انتخاب‌نشده همان گام «اجرا نشد» می‌گیرد، نه بعد از پایان گردش،
     * تا در روند گردشِ مرحلهٔ جاری هم دیده شود.
     */
    public function test_steps_on_the_unchosen_branch_are_skipped_while_the_chosen_one_waits(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $start = $this->node($workflow, 'start', 'start', null);
        $nodeA = $this->node($workflow, 'step-a', 'approval', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', 'approval', $steps['b']->id);
        $nodeC = $this->node($workflow, 'step-c', 'approval', $steps['c']->id);
        $end = $this->node($workflow, 'end', 'end', null);

        /* A دست مستقیم به C می‌رود؛ B شاخهٔ فرعی است که به C می‌پیوندد. */
        $this->edge($workflow, $start, $nodeA, 10);
        $this->edge($workflow, $nodeA, $nodeC, 20);
        $this->edge($workflow, $nodeA, $nodeB, 30, 'extra', 'مسیر فرعی');
        $this->edge($workflow, $nodeB, $nodeC, 40);
        $this->edge($workflow, $nodeC, $end, 50);

        $instance = $this->start($workflow, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);

        $fresh = $instance->fresh(['steps']);

        self::assertSame(
            'skipped',
            $fresh->steps->firstWhere('workflow_step_id', $steps['b']->id)->status
        );
        self::assertSame(
            'pending',
            $fresh->steps->firstWhere('workflow_step_id', $steps['c']->id)->status
        );

        $stepC = $fresh->steps->firstWhere('workflow_step_id', $steps['c']->id);

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.show', $stepC))
            ->assertOk()
            ->assertSee('اجرا نشد');
    }


    /**
     * بازگشت به مرحلهٔ قبل باید شاخهٔ کنارگذاشته را دوباره باز کند؛ وگرنه
     * مرحلهٔ «اجرا نشد» با تصمیم تازه هم هرگز فعال نمی‌شود.
     */
    public function test_returning_to_the_previous_step_reopens_the_skipped_branch(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        /* مرحلهٔ قبلی C در بوم A است؛ ترتیب خطی B را نشان می‌داد. */
        $steps['c']->update(['rejection_action' => 'return_previous']);

        $start = $this->node($workflow, 'start', 'start', null);
        $nodeA = $this->node($workflow, 'step-a', 'approval', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', 'approval', $steps['b']->id);
        $nodeC = $this->node($workflow, 'step-c', 'approval', $steps['c']->id);
        $end = $this->node($workflow, 'end', 'end', null);

        $this->edge($workflow, $start, $nodeA, 10);
        $this->edge($workflow, $nodeA, $nodeC, 20);
        $this->edge($workflow, $nodeA, $nodeB, 40, 'extra', 'مسیر فرعی');
        $this->edge($workflow, $nodeB, $nodeC, 50);
        $this->edge($workflow, $nodeC, $end, 60);

        $instance = $this->start($workflow, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);

        $fresh = $instance->fresh(['steps']);

        self::assertSame(
            'skipped',
            $fresh->steps->firstWhere('workflow_step_id', $steps['b']->id)->status
        );
        self::assertSame($this->stepId($fresh, $steps['c']), (int) $fresh->current_step_id);

        $instance = $this->reject($instance, $actor, $employee);

        $fresh = $instance->fresh(['steps']);

        self::assertSame($this->stepId($fresh, $steps['a']), (int) $fresh->current_step_id);
        self::assertNotSame(
            $this->stepId($fresh, $steps['b']),
            (int) $fresh->current_step_id
        );
        self::assertSame(
            'waiting',
            $fresh->steps->firstWhere('workflow_step_id', $steps['b']->id)->status
        );

        /* تصمیم تازه روی همان شاخهٔ فرعی حالا واقعاً اجرا می‌شود. */
        $instance = $this->approve($instance, $actor, $employee, 'extra');

        self::assertSame($this->stepId($instance, $steps['b']), (int) $instance->current_step_id);
    }


    /**
     * گردش بدون بوم، مرحلهٔ قبلی را همان‌طور که بود از ترتیب می‌گیرد.
     */
    public function test_a_workflow_without_a_saved_graph_returns_to_the_previous_step_by_order(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $steps['c']->update(['rejection_action' => 'return_previous']);

        $instance = $this->start($workflow, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);
        $instance = $this->reject($instance, $actor, $employee);

        $fresh = $instance->fresh(['steps']);

        self::assertSame($this->stepId($fresh, $steps['b']), (int) $fresh->current_step_id);
        self::assertSame(
            'waiting',
            $fresh->steps->firstWhere('workflow_step_id', $steps['c']->id)->status
        );
    }


    /**
     * چند شرط «و» روی یک یال: همه باید بخوانند؛ یکی که نخواند، شاخه کنار می‌رود.
     */
    public function test_several_and_conditions_on_one_edge_must_all_match(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $start = $this->node($workflow, 'start', 'start', null);
        $nodeA = $this->node($workflow, 'step-a', 'approval', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', 'approval', $steps['b']->id);
        $end = $this->node($workflow, 'end', 'end', null);

        $this->edge($workflow, $start, $nodeA, 10);
        $this->edge($workflow, $nodeA, $end, 20);
        $this->edge($workflow, $nodeA, $nodeB, 30, 'big_central', 'مبلغ بالا و انبار مرکزی', [
            'all' => [
                ['field' => 'amount', 'operator' => 'greater_than', 'value' => 1000],
                ['field' => 'warehouse', 'operator' => 'equals', 'value' => 'central'],
            ],
        ]);
        $this->edge($workflow, $nodeB, $end, 40);

        $both = $this->start($workflow, $actor, $employee, ['amount' => 5000, 'warehouse' => 'central']);
        $both = $this->approve($both, $actor, $employee);

        self::assertSame($this->stepId($both, $steps['b']), (int) $both->current_step_id);

        $half = $this->start($workflow, $actor, $employee, ['amount' => 5000, 'warehouse' => 'remote']);
        $half = $this->approve($half, $actor, $employee);

        self::assertSame('completed', $half->status);
        self::assertSame(
            'skipped',
            $half->fresh()->steps->firstWhere('workflow_step_id', $steps['b']->id)->status
        );
    }


    /**
     * سناریوی کامل از کارتابل: شاخهٔ انتخاب‌نشده «اجرا نشد»، «رد درخواست» مرحله را
     * به مرحلهٔ قبل برمی‌گرداند، شاخه دوباره «در انتظار» می‌شود، با انتخاب دوباره
     * فعل می‌شود و گردش تکمیل می‌شود.
     */
    public function test_a_rejected_step_reopens_the_skipped_branch_and_the_workflow_can_finish(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        /* B مرحله‌ای است که «رد درخواست» را به مرحلهٔ قبل برمی‌گرداند. */
        $steps['b']->update(['rejection_action' => 'return_previous']);

        $start = $this->node($workflow, 'start', 'start', null);
        $nodeA = $this->node($workflow, 'step-a', 'approval', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', 'approval', $steps['b']->id);
        $nodeC = $this->node($workflow, 'step-c', 'approval', $steps['c']->id);
        $end = $this->node($workflow, 'end', 'end', null);

        /* مسیر پیش‌فرض A→B؛ شاخهٔ دوم A→C. */
        $this->edge($workflow, $start, $nodeA, 10);
        $this->edge($workflow, $nodeA, $nodeB, 20);
        $this->edge($workflow, $nodeA, $nodeC, 30, 'branch-1', 'شاخهٔ دوم');
        $this->edge($workflow, $nodeB, $end, 40);
        $this->edge($workflow, $nodeC, $end, 50);

        $instance = $this->start($workflow, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);

        $fresh = $instance->fresh(['steps']);

        self::assertSame('pending', $this->step($fresh, $steps['b'])->status);
        self::assertSame('skipped', $this->step($fresh, $steps['c'])->status);

        /* رد مرحلهٔ B از کارتابل، مرحلهٔ قبلی را برمی‌گرداند. */
        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('approvals.act', $this->step($fresh, $steps['b'])), [
                'action' => 'reject',
                'comment' => 'رد آزمون',
            ])
            ->assertRedirect(route('approvals.index'));

        $fresh = $instance->fresh(['steps']);

        self::assertSame($this->stepId($fresh, $steps['a']), (int) $fresh->current_step_id);
        self::assertSame('pending', $this->step($fresh, $steps['a'])->status);
        self::assertSame('waiting', $this->step($fresh, $steps['b'])->status);
        self::assertSame('waiting', $this->step($fresh, $steps['c'])->status);

        /* شاخهٔ انتخاب‌نشده حالا دوباره در فرم مرحلهٔ A دیده می‌شود. */
        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.show', $this->step($fresh, $steps['a'])))
            ->assertOk()
            ->assertSee('شاخهٔ دوم');

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('approvals.act', $this->step($fresh, $steps['a'])), [
                'action' => 'approve',
                'transition_key' => 'branch-1',
            ])
            ->assertRedirect(route('approvals.index'));

        $fresh = $instance->fresh(['steps']);

        self::assertSame('skipped', $this->step($fresh, $steps['b'])->status);
        self::assertSame('pending', $this->step($fresh, $steps['c'])->status);

        /* مرحلهٔ بازگشته صفحهٔ اقدام دارد و گردش با آن تکمیل می‌شود. */
        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.show', $this->step($fresh, $steps['c'])))
            ->assertOk()
            ->assertSee('تأیید و ارسال به مرحله بعد');

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('approvals.act', $this->step($fresh, $steps['c'])), [
                'action' => 'approve',
            ])
            ->assertRedirect(route('approvals.index'));

        $fresh = $instance->fresh(['steps']);

        self::assertSame('completed', $fresh->status);
        self::assertNull($fresh->current_step_id);
    }


    /**
     * مرحله می‌تواند چند رفتار رد داشته باشد؛ تأییدکننده هنگام رد یکی را
     * از کارتابل انتخاب می‌کند و رفتاری که برای این مرحله مجاز نیست رد می‌شود.
     */
    public function test_the_approver_can_pick_one_of_the_allowed_rejection_behaviors(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $steps['c']->update([
            'rejection_action' => 'terminate',
            'settings' => [
                'approval_mode' => 'single',
                'rejection_actions' => ['terminate', 'return_first'],
            ],
        ]);

        $start = $this->node($workflow, 'start', 'start', null);
        $nodeA = $this->node($workflow, 'step-a', 'approval', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', 'approval', $steps['b']->id);
        $nodeC = $this->node($workflow, 'step-c', 'approval', $steps['c']->id);
        $end = $this->node($workflow, 'end', 'end', null);

        $this->edge($workflow, $start, $nodeA, 10);
        $this->edge($workflow, $nodeA, $nodeB, 20);
        $this->edge($workflow, $nodeB, $nodeC, 30);
        $this->edge($workflow, $nodeC, $end, 40);

        $instance = $this->start($workflow, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);

        $fresh = $instance->fresh(['steps']);

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.show', $this->step($fresh, $steps['c'])))
            ->assertOk()
            ->assertSee('در صورت رد، چه اتفاقی بیفتد؟')
            ->assertSee('بازگشت به مرحلهٔ اول');

        /* رفتاری که برای این مرحله تیک نخورده، پذیرفته نمی‌شود. */
        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('approvals.act', $this->step($fresh, $steps['c'])), [
                'action' => 'reject',
                'rejection_action' => 'return_previous',
            ])
            ->assertSessionHasErrors('rejection_action');

        self::assertSame(
            $this->stepId($fresh, $steps['c']),
            (int) $fresh->fresh()->current_step_id
        );

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('approvals.act', $this->step($fresh, $steps['c'])), [
                'action' => 'reject',
                'rejection_action' => 'return_first',
            ])
            ->assertRedirect(route('approvals.index'));

        $fresh = $instance->fresh(['steps']);

        self::assertSame($this->stepId($fresh, $steps['a']), (int) $fresh->current_step_id);
        self::assertSame('pending', $this->step($fresh, $steps['a'])->status);
        self::assertSame('waiting', $this->step($fresh, $steps['c'])->status);
    }


    /**
     * با رفتار «انتخاب مرحله»، تأییدکننده خودش مرحلهٔ مقصد را از فهرست
     * مراحل همین گردش انتخاب می‌کند.
     */
    public function test_the_approver_can_choose_the_step_to_return_to(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $steps['b']->update([
            'rejection_action' => 'return_choose',
            'settings' => [
                'approval_mode' => 'single',
                'rejection_actions' => ['return_choose'],
            ],
        ]);

        $start = $this->node($workflow, 'start', 'start', null);
        $nodeA = $this->node($workflow, 'step-a', 'approval', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', 'approval', $steps['b']->id);
        $nodeC = $this->node($workflow, 'step-c', 'approval', $steps['c']->id);
        $end = $this->node($workflow, 'end', 'end', null);

        $this->edge($workflow, $start, $nodeA, 10);
        $this->edge($workflow, $nodeA, $nodeB, 20);
        $this->edge($workflow, $nodeB, $nodeC, 30);
        $this->edge($workflow, $nodeC, $end, 40);

        $instance = $this->start($workflow, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);

        $fresh = $instance->fresh(['steps']);

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('approvals.show', $this->step($fresh, $steps['b'])))
            ->assertOk()
            ->assertSee('بازگشت به کدام مرحله؟')
            ->assertSee('مرحله A')
            ->assertSee('مرحله C');

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('approvals.act', $this->step($fresh, $steps['b'])), [
                'action' => 'reject',
                'rejection_action' => 'return_choose',
                'return_step_id' => $this->stepId($fresh, $steps['a']),
            ])
            ->assertRedirect(route('approvals.index'));

        $fresh = $instance->fresh(['steps']);

        self::assertSame($this->stepId($fresh, $steps['a']), (int) $fresh->current_step_id);
        self::assertSame('pending', $this->step($fresh, $steps['a'])->status);
        self::assertSame('waiting', $this->step($fresh, $steps['b'])->status);
    }


    /**
     * هر پنج رفتار «در صورت رد» از کارتابل: مقصد درخواست باید همان باشد که
     * طراح تیک زده است.
     */
    public function test_rejection_behavior_terminate_ends_the_request(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $this->linear_graph($workflow, $steps);

        $steps['b']->update(['rejection_action' => 'terminate']);

        $instance = $this->start($workflow, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);
        $instance = $this->rejectWith($instance, $actor, $employee, 'terminate');

        $fresh = $instance->fresh(['steps']);

        self::assertSame('rejected', $fresh->status);
        self::assertNull($fresh->current_step_id);
        self::assertSame('rejected', $this->step($fresh, $steps['b'])->status);
        self::assertSame('cancelled', $this->step($fresh, $steps['c'])->status);
    }


    public function test_rejection_behavior_return_previous_goes_back_one_step(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $this->linear_graph($workflow, $steps);

        $steps['b']->update(['rejection_action' => 'return_previous']);

        $instance = $this->start($workflow, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);
        $instance = $this->rejectWith($instance, $actor, $employee, 'return_previous');

        $fresh = $instance->fresh(['steps']);

        self::assertSame('pending', $fresh->status);
        self::assertSame($this->stepId($fresh, $steps['a']), (int) $fresh->current_step_id);
        self::assertSame('pending', $this->step($fresh, $steps['a'])->status);
        self::assertSame('waiting', $this->step($fresh, $steps['b'])->status);
    }


    /**
     * بازگشت به مرحلهٔ اول یعنی درخواست از نو تأیید می‌شود؛ مرحله‌های میانی
     * نباید «تأییدشده» بمانند و از روی آن‌ها بپرد.
     */
    public function test_rejection_behavior_return_first_restarts_the_whole_path(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $this->linear_graph($workflow, $steps);

        $steps['c']->update(['rejection_action' => 'return_first']);

        $instance = $this->start($workflow, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);
        $instance = $this->rejectWith($instance, $actor, $employee, 'return_first');

        $fresh = $instance->fresh(['steps']);

        self::assertSame('pending', $fresh->status);
        self::assertSame($this->stepId($fresh, $steps['a']), (int) $fresh->current_step_id);
        self::assertSame('pending', $this->step($fresh, $steps['a'])->status);
        self::assertSame('waiting', $this->step($fresh, $steps['b'])->status);
        self::assertSame('waiting', $this->step($fresh, $steps['c'])->status);

        $instance = $this->approve($instance, $actor, $employee);

        self::assertSame(
            $this->stepId($instance, $steps['b']),
            (int) $instance->current_step_id,
            'پس از بازگشت به مرحلهٔ اول، مرحلهٔ دوم باید دوباره تأیید شود.'
        );

        $instance = $this->approve($instance, $actor, $employee);

        self::assertSame($this->stepId($instance, $steps['c']), (int) $instance->current_step_id);

        $instance = $this->approve($instance, $actor, $employee);

        self::assertSame('completed', $instance->status);
    }


    public function test_rejection_behavior_return_choose_goes_to_the_chosen_step(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $this->linear_graph($workflow, $steps);

        $steps['c']->update(['rejection_action' => 'return_choose']);

        $instance = $this->start($workflow, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);

        $fresh = $instance->fresh(['steps']);

        $instance = $this->rejectWith(
            $instance,
            $actor,
            $employee,
            'return_choose',
            $this->stepId($fresh, $steps['b'])
        );

        $fresh = $instance->fresh(['steps']);

        self::assertSame('pending', $fresh->status);
        self::assertSame($this->stepId($fresh, $steps['b']), (int) $fresh->current_step_id);
        self::assertSame('pending', $this->step($fresh, $steps['b'])->status);
        self::assertSame('waiting', $this->step($fresh, $steps['c'])->status);
    }


    public function test_rejection_behavior_return_requester_returns_to_the_start(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $this->linear_graph($workflow, $steps);

        $steps['b']->update(['rejection_action' => 'return_requester']);

        $instance = $this->start($workflow, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);
        $instance = $this->rejectWith($instance, $actor, $employee, 'return_requester');

        $fresh = $instance->fresh(['steps']);

        self::assertSame('pending', $fresh->status);
        self::assertSame($this->stepId($fresh, $steps['a']), (int) $fresh->current_step_id);
        self::assertSame('pending', $this->step($fresh, $steps['a'])->status);
        self::assertSame('waiting', $this->step($fresh, $steps['c'])->status);
    }


    public function test_rejection_behavior_return_requester_goes_to_the_requester_step(): void
    {
        [$workflow, $actor, $employee, $steps] = $this->fixture();

        $this->linear_graph($workflow, $steps);

        $steps['a']->update(['approver_type' => 'requester']);
        $steps['c']->update(['rejection_action' => 'return_requester']);

        $instance = $this->start($workflow, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);
        $instance = $this->approve($instance, $actor, $employee);
        $instance = $this->rejectWith($instance, $actor, $employee, 'return_requester');

        $fresh = $instance->fresh(['steps']);

        self::assertSame('pending', $fresh->status);
        self::assertSame($this->stepId($fresh, $steps['a']), (int) $fresh->current_step_id);
        self::assertSame('pending', $this->step($fresh, $steps['a'])->status);
        self::assertSame('waiting', $this->step($fresh, $steps['b'])->status);
    }


    /**
     * start → A → B → C → پایان
     *
     * @param array{a: WorkflowStep, b: WorkflowStep, c: WorkflowStep} $steps
     */
    private function linear_graph(
        Workflow $workflow,
        array $steps
    ): void {

        $start = $this->node($workflow, 'start', 'start', null);
        $nodeA = $this->node($workflow, 'step-a', 'approval', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', 'approval', $steps['b']->id);
        $nodeC = $this->node($workflow, 'step-c', 'approval', $steps['c']->id);
        $end = $this->node($workflow, 'end', 'end', null);

        $this->edge($workflow, $start, $nodeA, 10);
        $this->edge($workflow, $nodeA, $nodeB, 20);
        $this->edge($workflow, $nodeB, $nodeC, 30);
        $this->edge($workflow, $nodeC, $end, 40);
    }


    /**
     * start → A → (default: پایان) و (شاخهٔ شرطی: B) → پایان
     *
     * @param array{a: WorkflowStep, b: WorkflowStep, c: WorkflowStep} $steps
     * @return array{0: WorkflowGraphNode, 1: WorkflowGraphNode}
     */
    private function conditional_graph(
        Workflow $workflow,
        array $steps
    ): array {

        $start = $this->node($workflow, 'start', 'start', null);
        $nodeA = $this->node($workflow, 'step-a', 'approval', $steps['a']->id);
        $nodeB = $this->node($workflow, 'step-b', 'approval', $steps['b']->id);
        $end = $this->node($workflow, 'end', 'end', null);

        $this->edge($workflow, $start, $nodeA, 10);
        $this->edge($workflow, $nodeA, $end, 20);
        $this->edge(
            $workflow,
            $nodeA,
            $nodeB,
            30,
            'big_amount',
            'مبلغ بالا',
            ['all' => [['field' => 'amount', 'operator' => 'greater_than', 'value' => 1000]]]
        );
        $this->edge($workflow, $nodeB, $end, 40);

        return [$nodeA, $nodeB];
    }


    /**
     * @return array{0: Workflow, 1: User, 2: Employee, 3: array{a: WorkflowStep, b: WorkflowStep, c: WorkflowStep}}
     */
    private function fixture(): array
    {
        $suffix = Str::upper(Str::random(8));

        $company = Company::withoutGlobalScopes()->create([
            'name' => 'شرکت آزمون گراف '.$suffix,
            'code' => 'GRAPH-'.$suffix,
            'status' => 'active',
        ]);

        $role = Role::create([
            'company_id' => $company->id,
            'name' => 'graph_role_'.strtolower($suffix),
            'display_name' => 'نقش آزمون گراف',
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

        $actor = User::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'تأییدکنندهٔ آزمون گراف '.$suffix,
            'username' => 'graph-'.strtolower($suffix),
            'email' => 'graph-'.strtolower($suffix).'@example.test',
            'password' => bcrypt('test-password'),
            'role_id' => $role->id,
            'is_active' => true,
            'is_super_admin' => false,
        ]);

        $employee = Employee::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'user_id' => $actor->id,
            'personnel_code' => 'GRAPH-'.$suffix,
            'display_name' => 'تأییدکنندهٔ آزمون گراف',
            'is_active' => true,
        ]);

        $workflow = Workflow::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'گردش آزمون گراف '.$suffix,
            'code' => 'GRAPH-WF-'.$suffix,
            'process_type' => 'custom',
            'is_active' => true,
            'is_default' => false,
            'version' => 1,
        ]);

        $steps = [];

        foreach (['a' => 10, 'b' => 20, 'c' => 30] as $key => $sortOrder) {
            $steps[$key] = WorkflowStep::withoutGlobalScopes()->create([
                'workflow_id' => $workflow->id,
                'name' => 'مرحله '.strtoupper($key),
                'code' => 'GRAPH-'.strtoupper($key),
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


    private function step(
        WorkflowInstance $instance,
        WorkflowStep $step
    ): WorkflowInstanceStep {

        return $instance->steps->firstWhere('workflow_step_id', $step->id);
    }


    private function stepId(
        WorkflowInstance $instance,
        WorkflowStep $step
    ): int {

        return (int) $this->step($instance, $step)->id;
    }


    private function node(        Workflow $workflow,
        string $key,
        string $type,
        ?int $stepId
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


    private function edge(
        Workflow $workflow,
        WorkflowGraphNode $source,
        WorkflowGraphNode $target,
        int $sortOrder,
        string $transitionKey = 'default',
        ?string $label = null,
        ?array $conditions = null
    ): void {

        WorkflowGraphEdge::query()->create([
            'workflow_id' => $workflow->id,
            'source_node_id' => $source->id,
            'target_node_id' => $target->id,
            'transition_key' => $transitionKey,
            'label' => $label,
            'conditions' => $conditions,
            'sort_order' => $sortOrder,
            'is_active' => true,
        ]);
    }


    /** @param array<string, mixed> $context */
    private function start(
        Workflow $workflow,
        User $actor,
        Employee $employee,
        array $context = []
    ): WorkflowInstance {

        return app(WorkflowRuntimeService::class)->start(
            $workflow,
            $employee,
            $actor,
            context: $context
        );
    }


    private function approve(
        WorkflowInstance $instance,
        User $actor,
        Employee $employee,
        ?string $transitionKey = null
    ): WorkflowInstance {

        return app(WorkflowRuntimeService::class)->approve(
            $instance,
            $employee,
            $actor,
            transitionKey: $transitionKey
        );
    }


    private function reject(
        WorkflowInstance $instance,
        User $actor,
        Employee $employee
    ): WorkflowInstance {

        return app(WorkflowRuntimeService::class)->reject(
            $instance,
            $employee,
            $actor,
            'رد آزمون'
        );
    }


    private function rejectWith(
        WorkflowInstance $instance,
        User $actor,
        Employee $employee,
        string $rejectionAction,
        ?int $returnStepId = null
    ): WorkflowInstance {

        return app(WorkflowRuntimeService::class)->reject(
            $instance,
            $employee,
            $actor,
            'رد آزمون',
            $rejectionAction,
            $returnStepId
        );
    }
}
