<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Workflow;
use App\Services\AuditLogService;
use App\Services\WorkflowConditionEvaluator;
use App\Services\WorkflowGraphDesignerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class WorkflowGraphController extends Controller
{
    public function saveLayout(
        Request $request,
        Workflow $workflow,
        WorkflowGraphDesignerService $designer,
        AuditLogService $auditLogService
    ): JsonResponse {
        $this->ensureVisible($request->user(), $workflow);

        $data = $request->validate([
            'nodes' => ['required', 'array', 'min:2'],
            'nodes.*.id' => ['required', 'integer', 'distinct'],
            'nodes.*.x' => ['required', 'integer', 'between:0,12000'],
            'nodes.*.y' => ['required', 'integer', 'between:0,7000'],
            'viewport' => ['nullable', 'array'],
            'viewport.x' => ['nullable', 'numeric', 'between:-10000,10000'],
            'viewport.y' => ['nullable', 'numeric', 'between:-10000,10000'],
            'viewport.zoom' => ['nullable', 'numeric', 'between:0.4,2'],
        ]);

        $designer->saveLayout($workflow, $data['nodes'], $data['viewport'] ?? null);

        $auditLogService->log(
            action: 'workflow.graph.layout_saved',
            subject: $workflow,
            newValues: [
                'node_count' => count($data['nodes']),
                'viewport' => $data['viewport'] ?? null,
            ],
            description: 'چیدمان بوم گردش‌کار «'.$workflow->name.'» به‌روزرسانی شد.',
            request: $request
        );

        return response()->json(['ok' => true]);
    }

    public function storeNode(
        Request $request,
        Workflow $workflow,
        WorkflowGraphDesignerService $designer,
        AuditLogService $auditLogService
    ): JsonResponse {
        $this->ensureVisible($request->user(), $workflow);

        $data = $request->validate([
            'node_type' => ['required', Rule::in(['join'])],
            'join_policy' => ['nullable', Rule::in(['all', 'any'])],
        ]);

        $joinCount = $workflow->graphNodes()->where('node_type', 'join')->count();

        $node = $designer->createJoinNode(
            $workflow,
            320 + (($workflow->graphNodes()->count() % 6) * 70),
            150 + (($joinCount % 5) * 90),
            $data['join_policy'] ?? 'all'
        );

        $auditLogService->log(
            action: 'workflow.graph.node_created',
            subject: $workflow,
            newValues: [
                'node_id' => $node->id,
                'node_type' => $node->node_type,
                'configuration' => $node->configuration,
            ],
            description: 'گره اتصال در بوم گردش‌کار «'.$workflow->name.'» اضافه شد.',
            request: $request
        );

        return response()->json([
            'ok' => true,
            'node_id' => $node->id,
            'join_policy' => $node->configuration['join_policy'] ?? 'all',
        ]);
    }

    public function connect(
        Request $request,
        Workflow $workflow,
        WorkflowGraphDesignerService $designer,
        AuditLogService $auditLogService
    ): JsonResponse {
        $this->ensureVisible($request->user(), $workflow);

        $data = $request->validate([
            'source_node_id' => ['required', 'integer'],
            'target_node_id' => ['required', 'integer'],
        ]);

        $edge = $designer->connectNodes(
            $workflow,
            (int) $data['source_node_id'],
            (int) $data['target_node_id']
        );

        $auditLogService->log(
            action: 'workflow.graph.edge_connected',
            subject: $workflow,
            newValues: [
                'edge_id' => $edge->id,
                'source_node_id' => $edge->source_node_id,
                'target_node_id' => $edge->target_node_id,
            ],
            description: 'اتصال جدیدی در بوم گردش‌کار «'.$workflow->name.'» ایجاد شد.',
            request: $request
        );

        return response()->json([
            'ok' => true,
            'edge_id' => $edge->id,
            'transition_key' => $edge->transition_key,
            'auto_branch_key' => $edge->transition_key !== 'default',
        ]);
    }

    public function updateEdge(
        Request $request,
        Workflow $workflow,
        int $edge,
        WorkflowGraphDesignerService $designer,
        AuditLogService $auditLogService
    ): JsonResponse {
        $this->ensureVisible($request->user(), $workflow);

        $data = $request->validate([
            'transition_key' => ['nullable', 'string', 'max:80'],
            'label' => ['nullable', 'string', 'max:120'],
            'conditions' => ['nullable', 'array'],
            'conditions.field' => ['nullable', 'string', 'max:120'],
            'conditions.operator' => ['nullable', 'string', Rule::in(WorkflowConditionEvaluator::OPERATORS)],
            'conditions.value' => ['nullable'],
            'conditions.all' => ['nullable', 'array', 'max:10'],
            'conditions.all.*' => ['array'],
            'conditions.all.*.field' => ['nullable', 'string', 'max:120'],
            'conditions.all.*.operator' => ['nullable', 'string', Rule::in(WorkflowConditionEvaluator::OPERATORS)],
            'conditions.all.*.value' => ['nullable'],
        ]);

        $updated = $designer->updateEdge(
            $workflow,
            $edge,
            $data['transition_key'] ?? null,
            $data['label'] ?? null,
            $data['conditions'] ?? null,
            $request->exists('conditions')
        );

        $auditLogService->log(
            action: 'workflow.graph.edge_updated',
            subject: $workflow,
            newValues: [
                'edge_id' => $updated->id,
                'transition_key' => $updated->transition_key,
                'label' => $updated->label,
                'conditions' => $updated->conditions,
            ],
            description: 'شاخهٔ یک اتصال در بوم گردش‌کار «'.$workflow->name.'» به‌روزرسانی شد.',
            request: $request
        );

        return response()->json([
            'ok' => true,
            'transition_key' => $updated->transition_key,
            'label' => $updated->label,
            'conditions' => $updated->conditions,
        ]);
    }

    public function destroyEdge(
        Request $request,
        Workflow $workflow,
        int $edge,
        WorkflowGraphDesignerService $designer,
        AuditLogService $auditLogService
    ): JsonResponse {
        $this->ensureVisible($request->user(), $workflow);
        $designer->removeEdge($workflow, $edge);

        $auditLogService->log(
            action: 'workflow.graph.edge_removed',
            subject: $workflow,
            newValues: ['edge_id' => $edge],
            description: 'اتصالی از بوم گردش‌کار «'.$workflow->name.'» حذف شد.',
            request: $request
        );

        return response()->json(['ok' => true]);
    }

    private function ensureVisible(User $user, Workflow $workflow): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }

        if ((int) $user->company_id !== (int) $workflow->company_id) {
            abort(404);
        }
    }
}
