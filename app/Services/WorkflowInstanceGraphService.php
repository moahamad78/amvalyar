<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\WorkflowGraphEdge;
use App\Models\WorkflowGraphNode;
use App\Models\WorkflowInstance;
use App\Models\WorkflowInstanceEdge;
use App\Models\WorkflowInstanceNode;
use App\Models\WorkflowInstanceStep;
use Illuminate\Validation\ValidationException;

/**
 * اجرای گراف‌محور، سازگار با گردش‌های خطی موجود.
 *
 * در start() نسخهٔ ثابتی از بوم طراحی داخل خود درخواست کپی می‌شود؛ بنابراین
 * ویرایش بعدی طرح، درخواست در جریان را تغییر نمی‌دهد و تاریخچه قابل بازخوانی
 * می‌ماند. اگر گردش‌کار هنوز بوم قابل‌اجرا ندارد (یا گره‌ای به مرحلهٔ همین
 * نمونه وصل نیست)، handled=false برمی‌گردد و موتور همان ترتیب خطی sort_order
 * را ادامه می‌دهد.
 */
final class WorkflowInstanceGraphService
{
    public function __construct(
        private readonly WorkflowConditionEvaluator $conditionEvaluator
    ) {
    }


    /**
     * گراف را در نمونه کپی می‌کند و اولین مرحلهٔ قابل اجرا را برمی‌گرداند.
     */
    public function snapshot(
        WorkflowInstance $instance
    ): ?WorkflowInstanceStep {

        $nodes =
            WorkflowGraphNode::query()
                ->where(
                    'workflow_id',
                    $instance->workflow_id
                )
                ->where(
                    'is_active',
                    true
                )
                ->orderBy('position_x')
                ->orderBy('id')
                ->get();


        if ($nodes->isEmpty()) {
            return null;
        }


        $startNodes =
            $nodes
                ->where(
                    'node_type',
                    'start'
                )
                ->values();


        if ($startNodes->count() !== 1) {
            return null;
        }


        $nodeIds =
            $nodes
                ->pluck('id')
                ->map(
                    fn (mixed $id): int => (int) $id
                )
                ->all();


        $edges =
            WorkflowGraphEdge::query()
                ->where(
                    'workflow_id',
                    $instance->workflow_id
                )
                ->where(
                    'is_active',
                    true
                )
                ->whereIn(
                    'source_node_id',
                    $nodeIds
                )
                ->whereIn(
                    'target_node_id',
                    $nodeIds
                )
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();


        if ($edges->isEmpty()) {
            return null;
        }


        $instanceSteps =
            WorkflowInstanceStep::query()
                ->where(
                    'workflow_instance_id',
                    $instance->id
                )
                ->get();


        if ($instanceSteps->isEmpty()) {
            return null;
        }


        $stepsByWorkflowStepId = [];

        foreach ($instanceSteps as $instanceStep) {
            $stepsByWorkflowStepId[
                (int) $instanceStep->workflow_step_id
            ] = $instanceStep;
        }


        /*
         * بوم نیمه‌کاره یا گره‌ای که مرحله‌اش در این نمونه نیست، نباید
         * درخواست را وسط مسیر رها کند؛ در این حالت اجرای خطی معتبر است.
         */

        foreach ($nodes as $node) {

            if (
                in_array(
                    $node->node_type,
                    ['start', 'end', 'join'],
                    true
                )
            ) {
                continue;
            }


            if (
                $node->workflow_step_id === null
                ||
                !isset(
                    $stepsByWorkflowStepId[
                        (int) $node->workflow_step_id
                    ]
                )
            ) {
                return null;
            }
        }


        $sortOrder = 10;

        foreach ($nodes as $node) {

            WorkflowInstanceNode::query()
                ->firstOrCreate(
                    [
                        'workflow_instance_id' =>
                            $instance->id,

                        'node_key' =>
                            $node->node_key,
                    ],
                    [
                        'workflow_instance_step_id' =>
                            $node->workflow_step_id !== null
                                ? $stepsByWorkflowStepId[
                                    (int) $node->workflow_step_id
                                ]->id
                                : null,

                        'workflow_graph_node_id' =>
                            $node->id,

                        'node_type' =>
                            $node->node_type,

                        'label' =>
                            $node->label,

                        'configuration' =>
                            $node->configuration,

                        'sort_order' =>
                            $sortOrder,
                    ]
                );


            $sortOrder += 10;
        }


        $nodeByGraphId = [];

        foreach (
            WorkflowInstanceNode::query()
                ->where(
                    'workflow_instance_id',
                    $instance->id
                )
                ->get()
            as $instanceNode
        ) {
            if ($instanceNode->workflow_graph_node_id !== null) {
                $nodeByGraphId[
                    (int) $instanceNode->workflow_graph_node_id
                ] = $instanceNode;
            }
        }


        foreach ($edges as $edge) {

            $source =
                $nodeByGraphId[
                    (int) $edge->source_node_id
                ]
                ?? null;

            $target =
                $nodeByGraphId[
                    (int) $edge->target_node_id
                ]
                ?? null;


            if (
                $source === null
                || $target === null
                || (int) $source->id === (int) $target->id
            ) {
                continue;
            }


            WorkflowInstanceEdge::query()
                ->firstOrCreate(
                    [
                        'workflow_instance_id' =>
                            $instance->id,

                        'source_node_id' =>
                            $source->id,

                        'target_node_id' =>
                            $target->id,

                        'transition_key' =>
                            $edge->transition_key ?: 'default',
                    ],
                    [
                        'conditions' =>
                            $edge->conditions,

                        'sort_order' =>
                            (int) $edge->sort_order,
                    ]
                );
        }


        $startNode =
            $nodeByGraphId[
                (int) $startNodes->first()->id
            ]
            ?? null;


        if ($startNode === null) {
            return null;
        }


        $visited = [];

        $result =
            $this->walk(
                (int) $startNode->id,
                $this->nodesById($instance),
                $this->edgesBySource($instance),
                $this->stepsById($instance),
                $visited,
                $instance->context ?? []
            );


        return $result['step'];
    }


    /**
     * گام بعدی از روی snapshot همین درخواست.
     *
     * handled=true و step=null یعنی مسیر به گره پایان رسید و گردش کامل است.
     * handled=false یعنی برای این مرحله یالی ثبت نشده و موتور باید ترتیب
     * خطی را ادامه دهد.
     *
     * transitionKey انتخاب تأییدکننده از شاخه‌های بوم است؛ فقط همان یال
     * خروجی دنبال می‌شود و کلید ناشناخته خطا می‌دهد تا تأیید بی‌صدا به
     * مسیر دیگری نرود.
     *
     * @return array{handled: bool, step: ?WorkflowInstanceStep}
     */
    public function advance(
        WorkflowInstance $instance,
        WorkflowInstanceStep $step,
        ?string $transitionKey = null
    ): array {

        $currentNode = null;

        foreach ($this->nodesById($instance) as $node) {
            if (
                $node->workflow_instance_step_id !== null
                && (int) $node->workflow_instance_step_id === (int) $step->id
            ) {
                $currentNode = $node;
                break;
            }
        }


        if ($currentNode === null) {
            return [
                'handled' => false,
                'step' => null,
            ];
        }


        $edgesBySource =
            $this->edgesBySource(
                $instance
            );


        $outgoing =
            $edgesBySource[(int) $currentNode->id]
            ?? [];


        if ($outgoing === []) {
            return [
                'handled' => false,
                'step' => null,
            ];
        }


        $transitionKey =
            $this->normalizeTransitionKey(
                $transitionKey
            );


        if (
            $transitionKey !== null
            && !$this->hasTransition(
                $outgoing,
                $transitionKey
            )
        ) {

            throw ValidationException::withMessages([
                'transition_key' =>
                    'شاخهٔ انتخاب‌شده در این مرحله وجود ندارد؛ صفحهٔ تأیید را دوباره باز کنید.',
            ]);
        }


        $visited = [];

        $result =
            $this->walk(
                (int) $currentNode->id,
                $this->nodesById($instance),
                $edgesBySource,
                $this->stepsById($instance),
                $visited,
                $instance->context ?? [],
                $transitionKey
            );


        if ($result['end']) {
            return [
                'handled' => true,
                'step' => null,
            ];
        }


        if ($result['step'] !== null) {
            return [
                'handled' => true,
                'step' => $result['step'],
            ];
        }


        return [
            'handled' => false,
            'step' => null,
        ];
    }


    /**
     * آیا هر مرحلهٔ این نمونه گرهٔ خودش را در snapshot دارد؟
     *
     * بوم ناقص نباید مرحله‌ای را «رد شد» کند؛ در آن حالت موتور ترتیب
     * خطی را ادامه می‌دهد و همان مرحله ممکن است بعداً اجرا شود.
     */
    public function coversAllSteps(WorkflowInstance $instance): bool
    {
        $stepCount = WorkflowInstanceStep::query()
            ->where('workflow_instance_id', $instance->id)
            ->count();

        if ($stepCount === 0) {
            return false;
        }

        $nodeStepCount = WorkflowInstanceNode::query()
            ->where('workflow_instance_id', $instance->id)
            ->whereNotNull('workflow_instance_step_id')
            ->distinct()
            ->count('workflow_instance_step_id');

        return $nodeStepCount >= $stepCount;
    }


    /**
     * مرحلهٔ قبلی این مرحله در بوم همین نمونه.
     *
     * از میان مراحلی که یالی به گرهٔ این مرحله دارند، مرحله‌ای که دیرتر
     * اقدام شده قبلی است. `null` یعنی بوم این نمونه مرحلهٔ قبلی را نمی‌شناسد
     * (بوم ناقص یا مرحلهٔ بی‌گره) و موتور باید به ترتیب قدیمی برگردد. از میان
     * دو مرحلهٔ بدون اقدام، ترتیب بوم تعیین می‌کند؛ تا شاخهٔ کنارگذاشته
     * («رد شد») به جای شاخهٔ اجراشده قبلی انتخاب نشود.
     */
    public function previousStep(
        WorkflowInstance $instance,
        WorkflowInstanceStep $step
    ): ?WorkflowInstanceStep {

        if (!$this->coversAllSteps($instance)) {
            return null;
        }


        $nodes = $this->nodesById($instance);
        $stepsById = $this->stepsById($instance);
        $currentNode = null;


        foreach ($nodes as $node) {
            if (
                $node->workflow_instance_step_id !== null
                && (int) $node->workflow_instance_step_id === (int) $step->id
            ) {
                $currentNode = $node;
                break;
            }
        }


        if ($currentNode === null) {
            return null;
        }


        $candidates = [];


        foreach (
            WorkflowInstanceEdge::query()
                ->where('workflow_instance_id', $instance->id)
                ->where('target_node_id', $currentNode->id)
                ->get()
            as $edge
        ) {
            $sourceNode =
                $nodes[(int) $edge->source_node_id]
                ?? null;


            if ($sourceNode === null || $sourceNode->workflow_instance_step_id === null) {
                continue;
            }


            $sourceStep =
                $stepsById[(int) $sourceNode->workflow_instance_step_id]
                ?? null;


            if ($sourceStep === null || (int) $sourceStep->id === (int) $step->id) {
                continue;
            }


            $candidates[(int) $sourceStep->id] = $sourceStep;
        }


        if ($candidates === []) {
            return null;
        }


        $candidates = array_values($candidates);


        usort(
            $candidates,
            fn (
                WorkflowInstanceStep $first,
                WorkflowInstanceStep $second
            ): int =>
                [
                    $second->acted_at === null ? 0 : 1,
                    $second->acted_at?->getTimestamp() ?? 0,
                    (int) $second->sort_order,
                    (int) $second->id,
                ]
                <=>
                [
                    $first->acted_at === null ? 0 : 1,
                    $first->acted_at?->getTimestamp() ?? 0,
                    (int) $first->sort_order,
                    (int) $first->id,
                ]
        );


        return $candidates[0];
    }


    /**
     * شناسهٔ مراحلی که از این مرحله با یال‌های همین نمونه قابل دسترسی‌اند.
     *
     * شرط یال‌ها اینجا نادیده گرفته می‌شود؛ مرحله‌ای که شاید در گام بعدی
     * اجرا شود نباید «رد شد» بگیرد.
     *
     * @return list<int>
     */
    public function reachableStepIds(
        WorkflowInstance $instance,
        int $stepId
    ): array {

        $nodes = $this->nodesById($instance);
        $edgesBySource = $this->edgesBySource($instance);
        $currentNode = null;

        foreach ($nodes as $node) {
            if (
                $node->workflow_instance_step_id !== null
                && (int) $node->workflow_instance_step_id === $stepId
            ) {
                $currentNode = $node;
                break;
            }
        }


        if ($currentNode === null) {
            return [];
        }


        $queue = [(int) $currentNode->id];
        $visited = [];
        $stepIds = [];


        while ($queue !== []) {

            $nodeId = (int) array_shift($queue);


            if (isset($visited[$nodeId]) || !isset($nodes[$nodeId])) {
                continue;
            }


            $visited[$nodeId] = true;


            if ($nodes[$nodeId]->workflow_instance_step_id !== null) {
                $stepIds[] = (int) $nodes[$nodeId]->workflow_instance_step_id;
            }


            foreach ($edgesBySource[$nodeId] ?? [] as $edge) {
                $queue[] = (int) $edge->target_node_id;
            }
        }


        return array_values(array_unique($stepIds));
    }


    /**
     * شاخه‌های نام‌دار خروجی مرحله برای انتخاب در کارتابل.
     *
     * یال default مسیر اصلی است و در این فهرست نمی‌آید تا دکمهٔ پیش‌فرض
     * همان رفتار قبلی را داشته باشد.
     *
     * @return list<array{key: string, label: string}>
     */
    public function transitionOptions(
        WorkflowInstance $instance,
        WorkflowInstanceStep $step
    ): array {

        $currentNode = null;

        foreach ($this->nodesById($instance) as $node) {
            if (
                $node->workflow_instance_step_id !== null
                && (int) $node->workflow_instance_step_id === (int) $step->id
            ) {
                $currentNode = $node;
                break;
            }
        }


        if ($currentNode === null) {
            return [];
        }


        /*
         * snapshot یال‌ها فقط کلید و ترتیب را نگه می‌دارد؛ برچسب دکمه‌ها
         * نمایشی است و از همان اتصال بوم خوانده می‌شود و مسیر اجرا را
         * تغییر نمی‌دهد.
         */

        $labels = [];

        if ($currentNode->workflow_graph_node_id !== null) {

            foreach (
                WorkflowGraphEdge::query()
                    ->where(
                        'workflow_id',
                        $instance->workflow_id
                    )
                    ->where(
                        'source_node_id',
                        $currentNode->workflow_graph_node_id
                    )
                    ->get()
                as $designEdge
            ) {
                $designKey =
                    $this->normalizeTransitionKey(
                        $designEdge->transition_key
                    );


                if ($designKey !== null) {
                    $labels[$designKey] =
                        trim(
                            (string) $designEdge->label
                        );
                }
            }
        }


        $options = [];

        foreach (
            WorkflowInstanceEdge::query()
                ->where(
                    'workflow_instance_id',
                    $instance->id
                )
                ->where(
                    'source_node_id',
                    $currentNode->id
                )
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
            as $edge
        ) {
            $key =
                $this->normalizeTransitionKey(
                    $edge->transition_key
                );


            if ($key === null || isset($options[$key])) {
                continue;
            }


                        $label =
                $labels[$key]
                ?? '';

            /* شاخهٔ بی‌برچسب کلید لاتین را در کارتابل نشان می‌داد؛ شمارهٔ فارسی می‌گیرد. */
            if ($label === '') {
                $label = 'شاخهٔ '.(count($options) + 1);
            }

            $options[$key] = [
                'key' => $key,
                'label' => $label,
            ];
        }


        return array_values(
            $options
        );
    }


    /** کلید خالی یا default همان مسیر اصلی (یال پیش‌فرض) است. */
    public function normalizeTransitionKey(
        ?string $transitionKey
    ): ?string {

        $transitionKey =
            trim(
                (string) $transitionKey
            );


        return $transitionKey === ''
            || $transitionKey === 'default'
                ? null
                : $transitionKey;
    }


    /** @param list<WorkflowInstanceEdge> $outgoing */
    private function hasTransition(
        array $outgoing,
        string $transitionKey
    ): bool {

        foreach ($outgoing as $edge) {
            if (
                $this->normalizeTransitionKey(
                    $edge->transition_key
                ) === $transitionKey
            ) {
                return true;
            }
        }


        return false;
    }


    /**
     * @param  array<int, WorkflowInstanceNode>       $nodes
     * @param  array<int, list<WorkflowInstanceEdge>> $edgesBySource
     * @param  array<int, WorkflowInstanceStep>       $stepsById
     * @param  array<int, bool>                       $visited
     * @param  array<string, mixed>                   $context
     * @param  ?string                                $preferredKey
     * @return array{step: ?WorkflowInstanceStep, end: bool}
     */
    private function walk(
        int $nodeId,
        array $nodes,
        array $edgesBySource,
        array $stepsById,
        array &$visited,
        array $context = [],
        ?string $preferredKey = null
    ): array {

        if (isset($visited[$nodeId])) {
            return [
                'step' => null,
                'end' => false,
            ];
        }


        $visited[$nodeId] = true;


        /*
         * یال default مسیر اصلی است؛ یال‌های دیگر (انشعاب‌های نام‌دار) بعد
         * از آن و به ترتیب sort_order پیمایش می‌شوند.
         */

        $outgoing =
            $edgesBySource[$nodeId]
            ?? [];


        if ($preferredKey !== null) {
            $outgoing =
                array_values(
                    array_filter(
                        $outgoing,
                        fn (WorkflowInstanceEdge $edge): bool =>
                            $this->normalizeTransitionKey(
                                $edge->transition_key
                            ) === $preferredKey
                    )
                );
        } else {

            /*
             * بدون انتخاب دستی، شرط یال‌ها خودکار عمل می‌کند: یالی که شرطش
             * با context این درخواست نمی‌خواند از دور خارج می‌شود و اگر هیچ
             * یال شرطی‌ای نماند، همان مسیر default قبلی ادامه می‌یابد.
             */

            $outgoing =
                array_values(
                    array_filter(
                        $outgoing,
                        fn (WorkflowInstanceEdge $edge): bool =>
                            $this->conditionEvaluator->matches(
                                $edge->conditions,
                                $context
                            )
                    )
                );
        }


        usort(
            $outgoing,
            fn (
                WorkflowInstanceEdge $first,
                WorkflowInstanceEdge $second
            ): int =>
                [
                    $this->edgeRank($first),
                    (int) $first->sort_order,
                    (int) $first->id,
                ]
                <=>
                [
                    $this->edgeRank($second),
                    (int) $second->sort_order,
                    (int) $second->id,
                ]
        );


        foreach ($outgoing as $edge) {

            $target =
                $nodes[
                    (int) $edge->target_node_id
                ]
                ?? null;


            if ($target === null) {
                continue;
            }


            if ($target->workflow_instance_step_id !== null) {

                $targetStep =
                    $stepsById[
                        (int) $target->workflow_instance_step_id
                    ]
                    ?? null;


                if (
                    $targetStep !== null
                    && $targetStep->status === 'waiting'
                ) {
                    return [
                        'step' => $targetStep,
                        'end' => false,
                    ];
                }
            } elseif ($target->node_type === 'join') {

                /*
                 * گره اتصال با سیاست «all» وقتی عبور می‌کند که هیچ مسیر ورودی
                 * دیگری در حالت «در انتظار اقدام» نباشد؛ شاخه‌ای که هرگز فعال
                 * نشده (مسیر انتخاب‌نشده) مانع عبور نیست.
                 */

                if (!$this->joinSatisfied((int) $target->id, $target, $nodes, $edgesBySource, $stepsById)) {
                    continue;
                }
            } elseif ($target->node_type === 'end') {

                return [
                    'step' => null,
                    'end' => true,
                ];
            }


            /* مرحلهٔ انجام‌شده یا گره میانی: ادامهٔ همان مسیر. */

            $deeper =
                $this->walk(
                    (int) $target->id,
                    $nodes,
                    $edgesBySource,
                    $stepsById,
                    $visited,
                    $context
                );
            // شاخه فقط برای همین تصمیم انتخاب می‌شود؛ گام‌های بعدی از مسیر
            // عادی بوم (default و سپس ترتیب یال‌ها) ادامه می‌یابند.


            if (
                $deeper['step'] !== null
                || $deeper['end']
            ) {
                return $deeper;
            }
        }


        return [
            'step' => null,
            'end' => false,
        ];
    }


    /**
     * آیا همهٔ مسیرهای ورودی گره اتصال به پایان رسیده‌اند؟
     *
     * سیاست پیش‌فرض «all» است؛ «any» همیشه عبور می‌دهد. مرحلهٔ «pending» یعنی
     * مسیر موازی دیگری هنوز منتظر اقدام است و عبور نمی‌دهیم؛ سایر وضعیت‌ها
     * (تأییدشده، ردشدهٔ شاخه، در انتظارِ هرگز فعال‌نشده) مانع نیستند.
     *
     * @param  array<int, WorkflowInstanceNode>       $nodes
     * @param  array<int, list<WorkflowInstanceEdge>> $edgesBySource
     * @param  array<int, WorkflowInstanceStep>       $stepsById
     */
    private function joinSatisfied(
        int $joinId,
        WorkflowInstanceNode $joinNode,
        array $nodes,
        array $edgesBySource,
        array $stepsById
    ): bool {

        $policy = $joinNode->configuration['join_policy'] ?? 'all';

        if ($policy === 'any') {
            return true;
        }


        foreach ($edgesBySource as $edges) {
            foreach ($edges as $edge) {
                if ((int) $edge->target_node_id !== $joinId) {
                    continue;
                }

                $source = $nodes[(int) $edge->source_node_id] ?? null;

                if ($source === null || $source->workflow_instance_step_id === null) {
                    continue;
                }

                $sourceStep = $stepsById[(int) $source->workflow_instance_step_id] ?? null;

                if ($sourceStep !== null && $sourceStep->status === 'pending') {
                    return false;
                }
            }
        }


        return true;
    }


    /**
     * رتبهٔ یال در پیمایش: یال شرطیِ منطبق پیش از مسیر default و انشعاب
     * بی‌شرط می‌آید تا شرط بوم بدون انتخاب دستی مسیر را تعیین کند.
     */
    private function edgeRank(
        WorkflowInstanceEdge $edge
    ): int {

        if (
            is_array($edge->conditions)
            && $edge->conditions !== []
        ) {
            return 0;
        }


        return $edge->transition_key === 'default' ? 1 : 2;
    }


    /** @return array<int, WorkflowInstanceNode> */
    private function nodesById(
        WorkflowInstance $instance
    ): array {

        $nodes = [];

        foreach (
            WorkflowInstanceNode::query()
                ->where(
                    'workflow_instance_id',
                    $instance->id
                )
                ->get()
            as $node
        ) {
            $nodes[(int) $node->id] = $node;
        }


        return $nodes;
    }


    /** @return array<int, list<WorkflowInstanceEdge>> */
    private function edgesBySource(
        WorkflowInstance $instance
    ): array {

        $edges = [];

        foreach (
            WorkflowInstanceEdge::query()
                ->where(
                    'workflow_instance_id',
                    $instance->id
                )
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
            as $edge
        ) {
            $edges[(int) $edge->source_node_id][] = $edge;
        }


        return $edges;
    }


    /** @return array<int, WorkflowInstanceStep> */
    private function stepsById(
        WorkflowInstance $instance
    ): array {

        $steps = [];

        foreach (
            WorkflowInstanceStep::query()
                ->where(
                    'workflow_instance_id',
                    $instance->id
                )
                ->get()
            as $step
        ) {
            $steps[(int) $step->id] = $step;
        }


        return $steps;
    }
}
