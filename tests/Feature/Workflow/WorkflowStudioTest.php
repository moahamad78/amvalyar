<?php

declare(strict_types=1);

namespace Tests\Feature\Workflow;

use App\Http\Controllers\WorkflowController;
use App\Http\Controllers\WorkflowStepController;
use App\Http\Middleware\EnsureActiveLoginSession;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowGraphEdge;
use App\Models\WorkflowGraphNode;
use App\Models\WorkflowStep;
use App\Services\WorkflowGraphDesignerService;
use App\Services\WorkflowReadinessService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

final class WorkflowStudioTest extends TestCase
{
    use DatabaseTransactions;

    public function test_studio_renders_the_safe_versioned_designer_for_a_real_company_workflow(): void
    {
        [$workflow, $actor] = $this->workflowWithSteps();

        $this->actingAs($actor);
        view()->share('errors', new ViewErrorBag());
        $request = Request::create('/workflows/'.$workflow->id.'/edit', 'GET');
        $request->setUserResolver(static fn () => $actor);

        $response = app(WorkflowController::class)->edit(
            $request,
            $workflow,
            app(WorkflowReadinessService::class),
            app(WorkflowGraphDesignerService::class)
        );
        $html = $response->render();

        self::assertStringContainsString('WORKFLOW STUDIO', $html);
        self::assertStringContainsString('کنترل آمادگی و انتشار', $html);
        self::assertStringContainsString('کپی امن به‌صورت پیش‌نویس', $html);
        self::assertStringContainsString('درخواست‌های در حال اجرا نسخهٔ زمان شروع خود را نگه می‌دارند', $html);
        self::assertStringContainsString('اجزای فرآیند', $html);
        self::assertStringContainsString('آخرین اجراها', $html);
        self::assertStringContainsString('data-reorder-url=', $html);
        self::assertStringContainsString('تأیید مدیر مالی', $html);
        self::assertStringContainsString('حالت تأیید نقش', $html);
    }

    public function test_step_form_persists_the_role_approval_mode_in_settings(): void
    {
        [$workflow, $actor] = $this->workflowWithSteps();

        $role = Role::query()->create([
            'company_id' => $workflow->company_id,
            'name' => 'studio_role_'.strtolower(substr(uniqid('', true), -6)),
            'display_name' => 'نقش آزمون استودیو',
            'is_active' => true,
            'is_system' => false,
        ]);

        $step = $workflow->steps()->where('code', 'FINANCE')->firstOrFail();
        $step->update(['settings' => ['approval_mode' => 'single', 'custom_key' => 'keep']]);

        $payload = [
            'name' => $step->name,
            'code' => $step->code,
            'step_type' => 'approval',
            'approver_type' => 'role',
            'approver_reference_id' => $role->id,
            'approval_mode' => 'role_queue',
            'rejection_action' => 'terminate',
            'due_hours' => 24,
            'is_required' => '1',
            'is_active' => '1',
        ];

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->put(route('workflows.steps.update', [$workflow, $step]), $payload)
            ->assertRedirect();

        self::assertSame('role_queue', $step->fresh()->settings['approval_mode']);

        $payload['approval_mode'] = 'role_all';

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->put(route('workflows.steps.update', [$workflow, $step]), $payload)
            ->assertRedirect();

        self::assertSame('role_all', $step->fresh()->settings['approval_mode']);
        self::assertSame('keep', $step->fresh()->settings['custom_key']);
    }

    public function test_step_form_persists_several_rejection_behaviors(): void
    {
        [$workflow, $actor] = $this->workflowWithSteps();

        $step = WorkflowStep::query()->create([
            'workflow_id' => $workflow->id,
            'name' => 'بازبینی آزمون',
            'code' => 'REVIEW',
            'step_type' => 'approval',
            'approver_type' => 'requester',
            'approver_reference_id' => null,
            'sort_order' => 30,
            'is_required' => true,
            'is_active' => true,
            'rejection_action' => 'terminate',
        ]);

        $this->actingAs($actor)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->put(route('workflows.steps.update', [$workflow, $step]), [
                'name' => $step->name,
                'code' => $step->code,
                'step_type' => 'approval',
                'approver_type' => 'requester',
                'approval_mode' => 'single',
                'rejection_actions' => ['return_first', 'return_choose'],
                'due_hours' => 24,
                'is_required' => '1',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $step->refresh();

        self::assertSame(['return_first', 'return_choose'], $step->settings['rejection_actions']);
        self::assertSame('return_first', $step->rejection_action);
    }

    /**
     * بوم باید مسیر بازگشت را هم نشان دهد: مرحله‌ای که «بازگشت به مرحله اول»
     * را مجاز می‌داند، یک خط چین به گره شروع می‌گیرد.
     */
    public function test_the_canvas_draws_the_return_line_to_the_start_node(): void
    {
        [$workflow, $actor] = $this->workflowWithSteps();

        $step = $workflow->steps()->where('code', 'FINANCE')->firstOrFail();

        /* مرحلهٔ مالی مرحلهٔ دوم است تا «بازگشت به مرحله اول» مقصد جدا داشته باشد. */
        $workflow->steps()->where('code', 'NOTIFY')->update(['sort_order' => 5]);

        $step->update([
            'settings' => [
                'approval_mode' => 'single',
                'rejection_actions' => ['return_first'],
            ],
        ]);

        $start = WorkflowGraphNode::query()->create([
            'workflow_id' => $workflow->id,
            'workflow_step_id' => null,
            'node_key' => 'start',
            'node_type' => 'start',
            'label' => 'شروع',
            'position_x' => 40,
            'position_y' => 40,
            'is_active' => true,
        ]);

        $stepNode = WorkflowGraphNode::query()->create([
            'workflow_id' => $workflow->id,
            'workflow_step_id' => $step->id,
            'node_key' => 'step-finance',
            'node_type' => 'approval',
            'label' => $step->name,
            'position_x' => 240,
            'position_y' => 40,
            'is_active' => true,
        ]);

        $end = WorkflowGraphNode::query()->create([
            'workflow_id' => $workflow->id,
            'workflow_step_id' => null,
            'node_key' => 'end',
            'node_type' => 'end',
            'label' => 'پایان',
            'position_x' => 440,
            'position_y' => 40,
            'is_active' => true,
        ]);

        WorkflowGraphEdge::query()->create([
            'workflow_id' => $workflow->id,
            'source_node_id' => $start->id,
            'target_node_id' => $stepNode->id,
            'transition_key' => 'default',
            'sort_order' => 10,
            'is_active' => true,
        ]);

        WorkflowGraphEdge::query()->create([
            'workflow_id' => $workflow->id,
            'source_node_id' => $stepNode->id,
            'target_node_id' => $end->id,
            'transition_key' => 'default',
            'sort_order' => 20,
            'is_active' => true,
        ]);

        $html = $this->renderEdit($workflow, $actor);

        self::assertStringContainsString('workflow-graph-return-edge', $html);
        self::assertStringContainsString('data-return-source="'.$stepNode->id.'"', $html);
        self::assertStringContainsString('data-return-target="'.$start->id.'"', $html);
        self::assertStringContainsString('خط چین نارنجی: مسیر بازگشت هنگام رد', $html);

        /* از اولین مرحله، «بازگشت به مرحله اول» در اجرا یعنی پایان فرآیند؛ پس خطی کشیده نمی‌شود. */
        $workflow->steps()->where('code', 'NOTIFY')->update(['sort_order' => 20]);

        $html = $this->renderEdit($workflow, $actor);

        self::assertStringNotContainsString('data-return-source="'.$stepNode->id.'"', $html);
    }


    private function renderEdit(Workflow $workflow, User $actor): string
    {
        $this->actingAs($actor);
        view()->share('errors', new ViewErrorBag());
        $request = Request::create('/workflows/'.$workflow->id.'/edit', 'GET');
        $request->setUserResolver(static fn () => $actor);

        return app(WorkflowController::class)->edit(
            $request,
            $workflow->fresh(),
            app(WorkflowReadinessService::class),
            app(WorkflowGraphDesignerService::class)
        )->render();
    }


    public function test_reordering_nodes_creates_a_new_workflow_version(): void
    {
        [$workflow, $actor] = $this->workflowWithSteps();
        $ids = $workflow->steps()->pluck('id')->all();
        $request = Request::create('/workflows/'.$workflow->id.'/steps/reorder', 'POST', [
            'step_ids' => array_reverse($ids),
        ]);
        $request->setUserResolver(static fn () => $actor);

        $response = app(WorkflowStepController::class)->reorder($request, $workflow);

        self::assertTrue($response->getData(true)['ok']);
        self::assertSame(4, (int) $workflow->fresh()->version);
        self::assertSame(array_reverse($ids), $workflow->fresh()->steps()->pluck('id')->all());
    }

    /** @return array{0: Workflow, 1: User} */
    private function workflowWithSteps(): array
    {
        $company = Company::query()->create([
            'name' => 'شرکت آزمون استودیو',
            'code' => 'STUDIO-'.strtoupper(substr(uniqid('', true), -8)),
            'max_users' => 10,
            'max_assets' => 100,
            'plan' => 'demo',
            'status' => 'demo',
        ]);
        $actor = User::query()->create([
            'company_id' => $company->id,
            'username' => 'studio-'.strtolower(substr(uniqid('', true), -8)),
            'name' => 'مدیر آزمون استودیو',
            'email' => 'studio-'.uniqid().'@example.test',
            'password' => bcrypt('test-password'),
            'is_active' => true,
            'is_super_admin' => true,
        ]);
        $workflow = Workflow::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'طراحی تست استودیو',
            'code' => 'STUDIO-'.strtoupper(substr(uniqid('', true), -8)),
            'process_type' => 'asset_transfer',
            'description' => 'گردش آزمایشی برای سنجش طراح گرافیکی',
            'is_active' => true,
            'is_default' => false,
            'version' => 3,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        foreach ([
            ['تأیید مدیر مالی', 'FINANCE', 'approval', 'role', 10],
            ['ثبت و اطلاع‌رسانی', 'NOTIFY', 'notification', 'system', 20],
        ] as [$name, $code, $type, $approver, $order]) {
            WorkflowStep::query()->create([
                'workflow_id' => $workflow->id,
                'name' => $name,
                'code' => $code,
                'step_type' => $type,
                'approver_type' => $approver,
                'approver_reference_id' => null,
                'sort_order' => $order,
                'is_required' => true,
                'is_active' => true,
                'rejection_action' => 'terminate',
                'due_hours' => 24,
            ]);
        }

        return [$workflow->fresh(['steps', 'company']), $actor];
    }
}
