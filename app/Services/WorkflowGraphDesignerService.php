<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Workflow;
use App\Models\WorkflowGraphEdge;
use App\Models\WorkflowGraphNode;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Owns the persisted visual graph for Workflow Studio.
 *
 * Each request copies this canvas into its own snapshot, so an in-flight
 * request keeps the route it started with.  Workflows without a usable canvas
 * still run on their linear sort_order path.
 */
final class WorkflowGraphDesignerService
{
    /** @return array{nodes: Collection<int, WorkflowGraphNode>, edges: Collection<int, WorkflowGraphEdge>} */
    public function designFor(Workflow $workflow): array
    {
        try {
            DB::transaction(function () use ($workflow): void {
                $workflow->loadMissing('steps');

                if ($workflow->graphNodes()->doesntExist()) {
                    $this->createInitialLinearGraph($workflow);

                    return;
                }

                // A stage can still be created from the familiar quick form. It
                // becomes a real graph node as soon as Studio is revisited.
                $this->appendMissingStepNodes($workflow);
            });
        } catch (QueryException $exception) {
            /*
             * دو تب هم‌زمان هر دو doesntExist() را true می‌دیدند و یکی با
             * نقض unique به خطای ۵۰۰ می‌خورد. در این حالت تراکنش دیگر گراف را
             * ساخته است و فقط باید دوباره خوانده شود؛ خطاهای واقعی دیتابیس
             * همچنان بالا می‌روند.
             */
            if (! in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                throw $exception;
            }
        }

        return [
            'nodes' => $workflow->graphNodes()
                ->with('workflowStep')
                ->orderBy('position_x')
                ->orderBy('id')
                ->get(),
            'edges' => $workflow->graphEdges()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(),
        ];
    }

    /** @param list<array{id: int, x: int, y: int}> $nodes */
    public function saveLayout(Workflow $workflow, array $nodes, ?array $viewport = null): void
    {
        $knownIds = $workflow->graphNodes()
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $submittedIds = array_map(
            fn (array $node): int => (int) $node['id'],
            $nodes
        );

        foreach ($submittedIds as $id) {
            if (!in_array($id, $knownIds, true)) {
                throw ValidationException::withMessages([
                    'nodes' => 'یکی از گره‌های ارسالی متعلق به این گردش‌کار نیست.',
                ]);
            }
        }

        DB::transaction(function () use ($workflow, $nodes, $viewport): void {
            foreach ($nodes as $node) {
                $workflow->graphNodes()
                    ->whereKey($node['id'])
                    ->update([
                        'position_x' => max(0, min(12000, (int) $node['x'])),
                        'position_y' => max(0, min(7000, (int) $node['y'])),
                    ]);
            }

            if ($viewport !== null) {
                $workflow->update([
                    'canvas_viewport' => [
                        'x' => max(-10000, min(10000, (int) ($viewport['x'] ?? 0))),
                        'y' => max(-10000, min(10000, (int) ($viewport['y'] ?? 0))),
                        'zoom' => max(0.4, min(2, (float) ($viewport['zoom'] ?? 1))),
                    ],
                ]);
            }

            $this->bumpGraphRevision($workflow);
        });
    }

    /**
     * شمارندهٔ ویرایش بوم؛ با هر ذخیرهٔ طراحی یکی بالا می‌رود تا در کارتابل و
     * صفحهٔ انتشار معلوم باشد این طرح چند بار عوض شده است.
     */
    private function bumpGraphRevision(Workflow $workflow): void
    {
        $workflow->forceFill([
            'graph_revision' => ((int) $workflow->graph_revision) + 1,
        ])->saveQuietly();
    }

    /**
     * گره اتصال (join) بدون مرحلهٔ اجرایی؛ چند مسیر ورودی را به هم می‌رساند.
     * سیاست «all» یعنی عبور پس از پایان همهٔ مسیرها و «any» یعنی با رسیدن اولین مسیر.
     */
    public function createJoinNode(
        Workflow $workflow,
        int $x = 0,
        int $y = 0,
        string $joinPolicy = 'all'
    ): WorkflowGraphNode {
        if (! in_array($joinPolicy, ['all', 'any'], true)) {
            throw ValidationException::withMessages([
                'join_policy' => 'سیاست اتصال باید all یا any باشد.',
            ]);
        }

        if ($workflow->graphNodes()->where('node_type', 'join')->count() >= 20) {
            throw ValidationException::withMessages([
                'node_type' => 'این بوم بیش از حد گره اتصال دارد.',
            ]);
        }

        $node = $workflow->graphNodes()->create([
            'node_key' => 'join-'.bin2hex(random_bytes(4)),
            'node_type' => 'join',
            'label' => 'اتصال مسیرها',
            'position_x' => max(0, min(12000, $x)),
            'position_y' => max(0, min(7000, $y)),
            'configuration' => ['join_policy' => $joinPolicy],
            'is_active' => true,
        ]);

        $this->bumpGraphRevision($workflow);

        return $node;
    }

    public function connectNodes(Workflow $workflow, int $sourceNodeId, int $targetNodeId): WorkflowGraphEdge
    {
        if ($sourceNodeId === $targetNodeId) {
            throw ValidationException::withMessages([
                'target_node_id' => 'گره مقصد باید با گره مبدأ متفاوت باشد.',
            ]);
        }

        $nodes = $workflow->graphNodes()
            ->whereIn('id', [$sourceNodeId, $targetNodeId])
            ->get()
            ->keyBy('id');
        $source = $nodes->get($sourceNodeId);
        $target = $nodes->get($targetNodeId);

        if ($source === null || $target === null) {
            throw ValidationException::withMessages([
                'source_node_id' => 'گره انتخاب‌شده متعلق به این گردش‌کار نیست.',
            ]);
        }

        if ($source->node_type === 'end' || $target->node_type === 'start') {
            throw ValidationException::withMessages([
                'nodes' => 'اتصال از گره پایان یا به گره شروع مجاز نیست.',
            ]);
        }

        /*
         * اگر از مقصد بتوان به مبدأ رسید، افزودن یال مبدأ→مقصد حلقهٔ بسته
         * می‌سازد. قبلاً یال ذخیره می‌شد و فقط اعتبارسنجی هشدار می‌داد.
         */
        if ($this->pathExists($workflow, (int) $target->id, (int) $source->id)) {
            throw ValidationException::withMessages([
                'target_node_id' => 'این اتصال یک حلقهٔ بسته می‌سازد؛ ابتدا اتصال برگشتی موجود را حذف کنید.',
            ]);
        }

        /*
         * هر گره فقط یک یال default دارد. یال دومی که default می‌گرفت در زمان
         * انتخاب مسیر بی‌صدا نادیده می‌ماند؛ پس از همان لحظهٔ اتصال کلید شاخهٔ
         * آزاد می‌گیرد تا شاخهٔ واقعی باشد و کاربر آن را ببیند.
         */
        $existingKeys = $workflow->graphEdges()
            ->where('source_node_id', $source->id)
            ->pluck('transition_key')
            ->map(fn (mixed $key): string => trim((string) $key))
            ->all();

        $transitionKey = in_array('default', $existingKeys, true)
            ? $this->freeBranchKey($existingKeys)
            : 'default';

        /* برچسب دکمهٔ تأیید به فارسی می‌آید؛ وگرنه کارتابل همان کلید لاتین را نشان می‌داد. */
        $autoLabel = $transitionKey === 'default'
            ? null
            : 'شاخهٔ '.substr($transitionKey, strlen('branch-'));

        $edge = $workflow->graphEdges()->firstOrCreate(
            [
                'source_node_id' => $source->id,
                'target_node_id' => $target->id,
                'transition_key' => $transitionKey,
            ],
            [
                'label' => $autoLabel,
                'sort_order' => ((int) $workflow->graphEdges()->max('sort_order')) + 10,
                'is_active' => true,
            ]
        );

        $this->bumpGraphRevision($workflow);

        return $edge;
    }

    /**
     * نخستین کلید شاخهٔ آزاد برای یالی که default را از دست داده است.
     *
     * @param list<string> $existingKeys
     */
    private function freeBranchKey(array $existingKeys): string
    {
        for ($index = 1; $index < 100; $index++) {
            $candidate = 'branch-'.$index;

            if (!in_array($candidate, $existingKeys, true)) {
                return $candidate;
            }
        }

        return 'branch-'.bin2hex(random_bytes(3));
    }

    private function pathExists(Workflow $workflow, int $from, int $to): bool
    {
        $adjacency = $this->adjacency(
            $workflow->graphEdges()
                ->where('is_active', true)
                ->get(['source_node_id', 'target_node_id']),
            'source_node_id'
        );

        return in_array($to, $this->reachableFrom($from, $adjacency), true);
    }

    /**
     * کلید انتقال، برچسب و شرط یک اتصال را تغییر می‌دهد تا شاخهٔ نام‌دار ساخته
     * شود. کلید خالی یعنی همان مسیر پیش‌فرض (default) و فیلد شرط خالی یعنی
     * بدون شرط (فقط انتخاب دستی).
     */
    public function updateEdge(
        Workflow $workflow,
        int $edgeId,
        ?string $transitionKey,
        ?string $label,
        ?array $conditions = null,
        bool $replaceConditions = true
    ): WorkflowGraphEdge {
        $edge = $workflow->graphEdges()->find($edgeId);

        if ($edge === null) {
            throw ValidationException::withMessages([
                'edge' => 'اتصال انتخاب‌شده پیدا نشد یا متعلق به این گردش‌کار نیست.',
            ]);
        }

        $transitionKey = trim((string) $transitionKey);

        if ($transitionKey === '') {
            $transitionKey = 'default';
        }

        if (preg_match('/^[A-Za-z0-9_\-]{1,80}$/', $transitionKey) !== 1) {
            throw ValidationException::withMessages([
                'transition_key' => 'کلید شاخه باید فقط حروف انگلیسی، رقم، خط تیره یا زیرخط باشد (حداکثر ۸۰ نویسه).',
            ]);
        }

        /*
         * کلید شاخه باید بین همهٔ خروجی‌های همان گره یکتا باشد، نه فقط بین
         * دو سر یک یال؛ وگرنه انتخاب تأییدکننده دو یال را همزمان نشانه
         * می‌رود و advance بر اساس sort_order یکی را برمی‌دارد.
         */

        $duplicate = $workflow->graphEdges()
            ->where('source_node_id', $edge->source_node_id)
            ->where('transition_key', $transitionKey)
            ->whereKeyNot($edge->getKey())
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'transition_key' => 'این کلید شاخه از همین گره قبلاً استفاده شده است؛ یک کلید دیگر انتخاب کنید.',
            ]);
        }

        $label = trim((string) $label);

        $attributes = [
            'transition_key' => $transitionKey,
            'label' => $label !== '' ? $label : null,
        ];

        /*
         * کلاینتی که فقط برچسب یا کلید شاخه را عوض می‌کند کلید conditions را
         * نمی‌فرستد؛ در این حالت شرط قبلی دست‌نخورده می‌ماند و پاک‌کردن فقط با
         * فرستادن صریح conditions:null انجام می‌شود.
         */
        if ($replaceConditions) {
            $attributes['conditions'] = $this->normalizeConditions($conditions);
        }

        $edge->update($attributes);

        $this->bumpGraphRevision($workflow);

        return $edge->fresh();
    }

    /**
     * شرط فرم بوم را به شکل استاندارد {field, operator, value} درمی‌آورد.
     * فیلد خالی یعنی «بدون شرط» و عملگر خالی همان equals است.
     *
     * @param array<string, mixed>|null $conditions
     * @return array{field: string, operator: string, value: mixed}|null
     */
    /**
     * شرط فرم بوم را به شکل استاندارد درمی‌آورد: یک قاعدهٔ {field, operator, value}
     * یا چند قاعدهٔ «و» به شکل {all: [قاعده، ...]}. فیلد خالی یعنی آن قاعده حذف
     * شود و اگر هیچ قاعده‌ای نماند، شرط پاک می‌شود.
     *
     * @param array<string, mixed>|null $conditions
     * @return array<string, mixed>|null
     */
    private function normalizeConditions(?array $conditions): ?array
    {
        if ($conditions === null) {
            return null;
        }

        $rawRules = isset($conditions['all']) && is_array($conditions['all'])
            ? $conditions['all']
            : [$conditions];

        $rules = [];

        foreach ($rawRules as $rule) {
            if (!is_array($rule)) {
                continue;
            }

            $field = trim((string) ($rule['field'] ?? ''));

            if ($field === '') {
                continue;
            }

            $operator = trim((string) ($rule['operator'] ?? ''));

            if ($operator === '') {
                $operator = 'equals';
            }

            if (!in_array($operator, WorkflowConditionEvaluator::OPERATORS, true)) {
                throw ValidationException::withMessages([
                    'conditions.operator' => 'عملگر شرط پشتیبانی نمی‌شود.',
                ]);
            }

            $value = $rule['value'] ?? null;

            if (is_string($value)) {
                $value = trim($value);
            }

            if (
                !in_array($operator, ['exists', 'empty'], true)
                && ($value === null || $value === '')
            ) {
                throw ValidationException::withMessages([
                    'conditions.value' => 'برای این عملگر، مقدار شرط لازم است.',
                ]);
            }

            $rules[] = [
                'field' => $field,
                'operator' => $operator,
                'value' => $value,
            ];
        }

        if ($rules === []) {
            return null;
        }

        return count($rules) === 1 ? $rules[0] : ['all' => $rules];
    }

    public function removeEdge(Workflow $workflow, int $edgeId): void
    {
        $edge = $workflow->graphEdges()->find($edgeId);

        if ($edge === null) {
            throw ValidationException::withMessages([
                'edge' => 'اتصال انتخاب‌شده پیدا نشد یا متعلق به این گردش‌کار نیست.',
            ]);
        }

        $edge->delete();

        $this->bumpGraphRevision($workflow);
    }

    /**
     * Validate the visual design without changing how existing requests run.
     *
     * @return array{ready: bool, blockers: list<string>, warnings: list<string>, node_count: int, edge_count: int}
     */
    public function validate(Workflow $workflow): array
    {
        $nodes = $workflow->graphNodes()
            ->where('is_active', true)
            ->get(['id', 'workflow_step_id', 'node_type', 'label']);
        $nodeIds = $nodes->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $edges = $workflow->graphEdges()
            ->where('is_active', true)
            ->whereIn('source_node_id', $nodeIds)
            ->whereIn('target_node_id', $nodeIds)
            ->get(['id', 'source_node_id', 'target_node_id', 'transition_key']);

        $blockers = [];
        $warnings = [];
        $starts = $nodes->where('node_type', 'start')->values();
        $ends = $nodes->where('node_type', 'end')->values();
        $businessNodes = $nodes
            ->reject(fn (WorkflowGraphNode $node): bool => in_array($node->node_type, ['start', 'end', 'join'], true))
            ->values();
        $joinNodes = $nodes->where('node_type', 'join')->values();

        if ($starts->count() !== 1) {
            $blockers[] = 'فرآیند باید دقیقاً یک گره شروع داشته باشد.';
        }

        if ($ends->count() !== 1) {
            $blockers[] = 'فرآیند باید دقیقاً یک گره پایان داشته باشد.';
        }

        if ($businessNodes->isEmpty()) {
            $blockers[] = 'حداقل یک گره عملیاتی یا تأیید به فرآیند اضافه کنید.';
        }

        if ($businessNodes->contains(fn (WorkflowGraphNode $node): bool => $node->workflow_step_id === null)) {
            $blockers[] = 'یک گره عملیاتی به مرحلهٔ اجرایی متصل نیست؛ آن را از نو ایجاد یا حذف کنید.';
        }

        $outgoing = $this->adjacency($edges, 'source_node_id');
        $incoming = $this->adjacency($edges, 'target_node_id');

        if ($starts->count() === 1) {
            $startId = (int) $starts->first()->id;
            $startOutgoing = count($outgoing[$startId] ?? []);
            if ($startOutgoing !== 1) {
                $blockers[] = 'گره شروع باید دقیقاً به یک گره بعدی متصل باشد.';
            }
        }

        if ($ends->count() === 1 && count($incoming[(int) $ends->first()->id] ?? []) < 1) {
            $blockers[] = 'گره پایان هنوز به مسیر فرآیند متصل نشده است.';
        }

        foreach ($businessNodes as $node) {
            $nodeId = (int) $node->id;
            if (count($incoming[$nodeId] ?? []) < 1 || count($outgoing[$nodeId] ?? []) < 1) {
                $blockers[] = 'گره «'.$node->label.'» ورودی یا خروجی ندارد.';
            }
        }

        foreach ($joinNodes as $node) {
            $nodeId = (int) $node->id;
            if (count($incoming[$nodeId] ?? []) < 2) {
                $blockers[] = 'گره اتصال «'.$node->label.'» باید حداقل دو مسیر ورودی داشته باشد.';
            }
            if (count($outgoing[$nodeId] ?? []) < 1) {
                $blockers[] = 'گره اتصال «'.$node->label.'» خروجی ندارد.';
            }
        }

        foreach ($businessNodes->where('node_type', 'decision') as $node) {
            $keys = $edges
                ->where('source_node_id', $node->id)
                ->pluck('transition_key')
                ->map(fn (mixed $key): string => trim((string) $key))
                ->unique();
            if ($keys->count() < 2) {
                $blockers[] = 'گره تصمیم «'.$node->label.'» باید حداقل دو خروجی با کلید متفاوت داشته باشد.';
            }
        }

        if ($starts->count() === 1 && $ends->count() === 1) {
            $reachable = $this->reachableFrom((int) $starts->first()->id, $outgoing);
            if (!in_array((int) $ends->first()->id, $reachable, true)) {
                $blockers[] = 'از گره شروع، مسیری تا گره پایان وجود ندارد.';
            }

            foreach ($businessNodes->concat($joinNodes) as $node) {
                if (!in_array((int) $node->id, $reachable, true)) {
                    $blockers[] = 'گره «'.$node->label.'» از گره شروع قابل دسترسی نیست.';
                }
            }
        }

        if ($this->containsCycle($nodeIds, $outgoing)) {
            $blockers[] = 'حلقهٔ بسته در مسیر شناسایی شد. اتصال برگشتی را حذف یا آن را به گردش بازگشتِ تعریف‌شده تبدیل کنید.';
        }

        if (collect($outgoing)->contains(fn (array $targets): bool => count($targets) > 1)) {
            $warnings[] = 'در این بوم انشعاب وجود دارد؛ تأییدکننده شاخهٔ نام‌دار را در کارتابل انتخاب می‌کند و اگر انتخاب نکند، یال default و سپس بقیه به ترتیب دنبال می‌شوند.';
        }

        if ($workflow->designer_mode !== 'graph') {
            $warnings[] = 'این گردش‌کار هنوز در حالت طراحی خطی علامت خورده است؛ درخواست‌های جدید از همین بوم پیروی می‌کنند.';
        }

        return [
            'ready' => $blockers === [],
            'blockers' => array_values(array_unique($blockers)),
            'warnings' => array_values(array_unique($warnings)),
            'node_count' => $nodes->count(),
            'edge_count' => $edges->count(),
        ];
    }

    private function createInitialLinearGraph(Workflow $workflow): void
    {
        $steps = $workflow->steps()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $start = $workflow->graphNodes()->create([
            'node_key' => 'start',
            'node_type' => 'start',
            'label' => 'شروع درخواست',
            'position_x' => 100,
            'position_y' => 290,
            'is_active' => true,
        ]);

        $previous = $start;
        $sortOrder = 10;

        foreach ($steps as $index => $step) {
            $node = $workflow->graphNodes()->create([
                'workflow_step_id' => $step->id,
                'node_key' => 'step-'.$step->id,
                'node_type' => $step->step_type,
                'label' => $step->name,
                'position_x' => 310 + ($index * 260),
                'position_y' => 260,
                'is_active' => $step->is_active,
            ]);

            $this->connect($workflow, $previous, $node, $sortOrder);
            $previous = $node;
            $sortOrder += 10;
        }

        $end = $workflow->graphNodes()->create([
            'node_key' => 'end',
            'node_type' => 'end',
            'label' => 'پایان و ثبت نتیجه',
            'position_x' => 350 + ($steps->count() * 260),
            'position_y' => 290,
            'is_active' => true,
        ]);

        $this->connect($workflow, $previous, $end, $sortOrder);
    }

    private function appendMissingStepNodes(Workflow $workflow): void
    {
        $existingStepIds = $workflow->graphNodes()
            ->whereNotNull('workflow_step_id')
            ->pluck('workflow_step_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $missing = $workflow->steps()
            ->whereNotIn('id', $existingStepIds)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($missing->isEmpty()) {
            return;
        }

        $end = $workflow->graphNodes()
            ->where('node_key', 'end')
            ->first();

        // A partially saved graph must be repaired in place. Re-creating the
        // whole graph here would duplicate the unique start node and discard a
        // designer's positions after an interrupted first save.
        if ($end === null) {
            $rightMost = (int) ($workflow->graphNodes()->max('position_x') ?? 100);

            $end = $workflow->graphNodes()->create([
                'node_key' => 'end',
                'node_type' => 'end',
                'label' => 'پایان و ثبت نتیجه',
                'position_x' => $rightMost + 260,
                'position_y' => 290,
                'is_active' => true,
            ]);
        }

        $lastBusinessNode = $workflow->graphNodes()
            ->whereNotIn('node_type', ['start', 'end'])
            ->orderByDesc('position_x')
            ->first();

        $previous = $lastBusinessNode
            ?? $workflow->graphNodes()->where('node_key', 'start')->firstOrFail();

        $existingEdge = $workflow->graphEdges()
            ->where('source_node_id', $previous->id)
            ->where('target_node_id', $end->id)
            ->first();

        $existingEdge?->delete();

        $sortOrder = ((int) $workflow->graphEdges()->max('sort_order')) + 10;
        $x = max((int) $previous->position_x + 260, 310);

        foreach ($missing as $step) {
            $node = $workflow->graphNodes()->create([
                'workflow_step_id' => $step->id,
                'node_key' => 'step-'.$step->id,
                'node_type' => $step->step_type,
                'label' => $step->name,
                'position_x' => $x,
                'position_y' => 260,
                'is_active' => $step->is_active,
            ]);

            $this->connect($workflow, $previous, $node, $sortOrder);
            $previous = $node;
            $sortOrder += 10;
            $x += 260;
        }

        $end->update(['position_x' => $x + 40]);
        $this->connect($workflow, $previous, $end, $sortOrder);
    }

    private function connect(Workflow $workflow, WorkflowGraphNode $source, WorkflowGraphNode $target, int $sortOrder): void
    {
        $workflow->graphEdges()->create([
            'source_node_id' => $source->id,
            'target_node_id' => $target->id,
            'transition_key' => 'default',
            'sort_order' => $sortOrder,
            'is_active' => true,
        ]);
    }

    /** @return array<int, list<int>> */
    private function adjacency(Collection $edges, string $key): array
    {
        $oppositeKey = $key === 'source_node_id' ? 'target_node_id' : 'source_node_id';
        $adjacency = [];

        foreach ($edges as $edge) {
            $adjacency[(int) $edge->{$key}][] = (int) $edge->{$oppositeKey};
        }

        return $adjacency;
    }

    /** @return list<int> */
    private function reachableFrom(int $origin, array $adjacency): array
    {
        $seen = [$origin => true];
        $queue = [$origin];

        while ($queue !== []) {
            $current = array_shift($queue);

            foreach ($adjacency[$current] ?? [] as $target) {
                if (!isset($seen[$target])) {
                    $seen[$target] = true;
                    $queue[] = $target;
                }
            }
        }

        return array_map('intval', array_keys($seen));
    }

    /** @param list<int> $nodeIds */
    private function containsCycle(array $nodeIds, array $adjacency): bool
    {
        $visiting = [];
        $visited = [];

        $walk = function (int $nodeId) use (&$walk, &$visiting, &$visited, $adjacency): bool {
            if (isset($visiting[$nodeId])) {
                return true;
            }

            if (isset($visited[$nodeId])) {
                return false;
            }

            $visiting[$nodeId] = true;
            foreach ($adjacency[$nodeId] ?? [] as $target) {
                if ($walk($target)) {
                    return true;
                }
            }

            unset($visiting[$nodeId]);
            $visited[$nodeId] = true;

            return false;
        };

        foreach ($nodeIds as $nodeId) {
            if ($walk($nodeId)) {
                return true;
            }
        }

        return false;
    }
}
