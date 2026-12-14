<?php

declare(strict_types=1);

namespace Tests\Feature\Workflow;

use App\Models\Company;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowStep;
use App\Services\WorkflowGraphDesignerService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class WorkflowGraphDesignerServiceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_it_creates_a_persisted_start_step_end_graph_and_rejects_a_cycle(): void
    {
        $suffix = strtoupper(substr(str_replace('.', '', uniqid('', true)), -8));
        $company = Company::withoutGlobalScopes()->create([
            'name' => 'شرکت آزمون بوم '.$suffix,
            'code' => 'GRAPH-'.$suffix,
            'is_active' => true,
        ]);
        $user = User::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'طراح آزمون',
            'username' => 'graph-'.$suffix,
            'email' => 'graph-'.$suffix.'@example.test',
            'password' => bcrypt('test-password'),
            'is_active' => true,
        ]);
        $workflow = Workflow::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'گردش آزمون بوم',
            'code' => 'GRAPH-WF-'.$suffix,
            'process_type' => 'custom',
            'is_active' => false,
            'is_default' => false,
            'version' => 1,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        $first = WorkflowStep::withoutGlobalScopes()->create([
            'workflow_id' => $workflow->id,
            'name' => 'مرحله اول',
            'code' => 'FIRST-'.$suffix,
            'step_type' => 'approval',
            'approver_type' => 'direct_manager',
            'sort_order' => 10,
            'is_required' => true,
            'is_active' => true,
            'rejection_action' => 'terminate',
        ]);
        $second = WorkflowStep::withoutGlobalScopes()->create([
            'workflow_id' => $workflow->id,
            'name' => 'مرحله دوم',
            'code' => 'SECOND-'.$suffix,
            'step_type' => 'action',
            'approver_type' => 'asset_manager',
            'sort_order' => 20,
            'is_required' => true,
            'is_active' => true,
            'rejection_action' => 'terminate',
        ]);

        $designer = app(WorkflowGraphDesignerService::class);
        $graph = $designer->designFor($workflow->fresh());

        self::assertCount(4, $graph['nodes']);
        self::assertCount(3, $graph['edges']);
        self::assertTrue($designer->validate($workflow->fresh())['ready']);

        $firstNode = $workflow->graphNodes()->where('workflow_step_id', $first->id)->firstOrFail();
        $secondNode = $workflow->graphNodes()->where('workflow_step_id', $second->id)->firstOrFail();
        $startNode = $workflow->graphNodes()->where('node_key', 'start')->firstOrFail();

        // A design-time shortcut from the start node is not a cycle, so it is
        // persisted like any other drawn connection. The start node already
        // owns the default edge, so the shortcut must get its own branch key
        // instead of becoming a second, silently ignored default.
        $edge = $designer->connectNodes($workflow, $startNode->id, $secondNode->id);

        self::assertDatabaseHas('workflow_graph_edges', [
            'id' => $edge->id,
            'workflow_id' => $workflow->id,
            'source_node_id' => $startNode->id,
            'target_node_id' => $secondNode->id,
            'transition_key' => 'branch-1',
            'label' => 'شاخهٔ 1',
        ]);

        $endNode = $workflow->graphNodes()->where('node_key', 'end')->firstOrFail();
        $nextEdge = $designer->connectNodes($workflow, $startNode->id, $endNode->id);

        self::assertSame('branch-2', $nextEdge->transition_key);
        self::assertSame('شاخهٔ 2', $nextEdge->label);

        // Connecting back the other way would close first -> second -> first.
        $this->expectException(ValidationException::class);
        $designer->connectNodes($workflow, $secondNode->id, $firstNode->id);
    }
}
