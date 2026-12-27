@php
    $graphNodes = $workflowGraph['nodes'];
    $graphEdges = $workflowGraph['edges'];
    $viewport = $workflow->canvas_viewport ?? ['x' => 0, 'y' => 0, 'zoom' => 1];

    /*
     * مسیر بازگشت هنگام رد.
     *
     * هر مرحله‌ای که «بازگشت به مرحله اول»، «بازگشت به درخواست‌کننده» یا
     * «بازگشت به مرحله قبل» را مجاز می‌داند، یک خط چین برگشتی روی بوم
     * می‌گیرد تا طراح مقصد رد را ببیند، نه فقط مسیر رفت تا پایان.
     *
     * مقصد «بازگشت به درخواست‌کننده» همان مقصد اجراست: مرحلهٔ خود
     * درخواست‌کننده اگر گردش چنین مرحله‌ای داشته باشد، وگرنه گره «شروع».
     */

    $graphNodesById = [];
    $graphIncomingByTarget = [];
    $graphStartNode = null;
    $graphFirstStepNode = null;
    $graphRequesterNodes = [];

    foreach ($graphNodes as $graphNode) {
        $graphNodesById[(int) $graphNode->id] = $graphNode;

        if ($graphNode->node_type === 'start' && $graphStartNode === null) {
            $graphStartNode = $graphNode;
        }

        if ($graphNode->workflowStep === null) {
            continue;
        }

        if (
            $graphFirstStepNode === null
            || [(int) $graphNode->workflowStep->sort_order, (int) $graphNode->id]
                < [(int) $graphFirstStepNode->workflowStep->sort_order, (int) $graphFirstStepNode->id]
        ) {
            $graphFirstStepNode = $graphNode;
        }

        if ($graphNode->workflowStep->approver_type === 'requester') {
            $graphRequesterNodes[] = $graphNode;
        }
    }

    usort(
        $graphRequesterNodes,
        fn ($left, $right) =>
            [(int) $left->workflowStep->sort_order, (int) $left->id]
            <=>
            [(int) $right->workflowStep->sort_order, (int) $right->id]
    );

    foreach ($graphEdges as $graphEdge) {
        $graphIncomingByTarget[(int) $graphEdge->target_node_id][] = $graphEdge;
    }

    $graphReturnEdges = [];

    foreach ($graphNodes as $graphNode) {
        $graphStep = $graphNode->workflowStep;

        if ($graphStep === null || in_array($graphNode->node_type, ['start', 'end'], true)) {
            continue;
        }

        $graphActions = $graphStep->settings['rejection_actions'] ?? null;

        $graphActions = is_array($graphActions) && $graphActions !== []
            ? $graphActions
            : [$graphStep->rejection_action];

        $returnTarget = null;
        $returnLabel = null;

        if (in_array('return_first', $graphActions, true)) {
            $returnTarget = $graphStartNode;
            $returnLabel = 'بازگشت به مرحله اول';
        } elseif (in_array('return_requester', $graphActions, true)) {
            $returnTarget = $graphStartNode;

            foreach ($graphRequesterNodes as $requesterNode) {
                if ((int) $requesterNode->workflowStep->sort_order < (int) $graphStep->sort_order) {
                    $returnTarget = $requesterNode;
                    break;
                }
            }

            $returnLabel = 'بازگشت به درخواست‌کننده';
        } elseif (in_array('return_previous', $graphActions, true)) {
            $previousEdge = null;

            foreach ($graphIncomingByTarget[(int) $graphNode->id] ?? [] as $candidateEdge) {
                if ($previousEdge === null || $candidateEdge->transition_key === 'default') {
                    $previousEdge = $candidateEdge;
                }
            }

            if ($previousEdge !== null) {
                $returnTarget = $graphNodesById[(int) $previousEdge->source_node_id] ?? null;
                $returnLabel = 'بازگشت به مرحله قبل';
            }
        }

        if ($returnTarget === null || (int) $returnTarget->id === (int) $graphNode->id) {
            continue;
        }

        /*
         * بازگشت از اولین مرحله به «شروع» یعنی همان مرحله، و موتور آن را
         * «پایان فرآیند» می‌داند؛ پس خطی هم کشیده نمی‌شود تا بوم با اجرا یکی باشد.
         */
        if (
            $graphFirstStepNode !== null
            && (int) $graphNode->id === (int) $graphFirstStepNode->id
            && (int) $returnTarget->id === (int) $graphStartNode?->id
        ) {
            continue;
        }

        $graphReturnEdges[] = [
            'source' => (int) $graphNode->id,
            'target' => (int) $returnTarget->id,
            'label' => $returnLabel,
        ];
    }
@endphp

<section class="view-panel" id="view-canvas">
    <div class="graph-toolbar" aria-label="ابزارهای طراحی بوم">
        <div class="graph-toolbar-group">
            <span class="graph-toolbar-label">بوم طراحی</span>
            <span class="graph-toolbar-note">{{ $graphValidation['node_count'] }} گره · {{ $graphValidation['edge_count'] }} اتصال · برای جابه‌جایی، فضای خالی را بکشید.</span>
            @if($graphReturnEdges !== [])
                <span class="graph-toolbar-note graph-toolbar-legend">خط چین نارنجی: مسیر بازگشت هنگام رد</span>
            @endif
        </div>
        <div class="graph-toolbar-actions">
            <button type="button" class="graph-tool" id="graph-zoom-out" title="کوچک‌نمایی">−</button>
            <button type="button" class="graph-tool" id="graph-zoom-reset" title="نمایش کامل">۱۰۰٪</button>
            <button type="button" class="graph-tool" id="graph-zoom-in" title="بزرگ‌نمایی">+</button>
            @if($canEdit)
                <button type="button" class="btn btn-primary btn-sm" id="graph-add-stage">+ گره عملیاتی</button>
                <span class="graph-save-state" id="graph-save-state">چیدمان ذخیره شده</span>
            @endif
        </div>
    </div>

    <div class="graph-validation {{ $graphValidation['ready'] ? 'ready' : 'not-ready' }}">
        <span class="graph-validation-icon">{{ $graphValidation['ready'] ? '✓' : '!' }}</span>
        <div>
            <strong>{{ $graphValidation['ready'] ? 'ساختار بوم قابل انتشار است' : 'پیش از انتشار، ساختار بوم را کامل کنید' }}</strong>
            @if($graphValidation['blockers'] !== [])
                <small>{{ implode(' · ', $graphValidation['blockers']) }}</small>
            @elseif($graphValidation['warnings'] !== [])
                <small>{{ implode(' · ', $graphValidation['warnings']) }}</small>
            @else
                <small>شروع، مراحل عملیاتی و پایان به‌درستی به هم متصل‌اند.</small>
            @endif
        </div>
    </div>

    <div class="graph-studio-shell">
        <aside class="graph-palette" aria-label="اجزای فرآیند">
            <div class="graph-palette-title">اجزای فرآیند</div>
            <div class="graph-palette-item"><span class="palette-symbol start-symbol">●</span><span><strong>شروع</strong><small>ثبت درخواست</small></span></div>
            <div
                class="graph-palette-item graph-palette-action {{ $canEdit ? '' : 'muted' }}"
                @if($canEdit) data-builder-type="approval" role="button" tabindex="0" title="افزودن مرحلهٔ تأیید" @endif
            >
                <span class="palette-symbol approval">✓</span><span><strong>تأیید</strong><small>مسئول انسانی</small></span>
            </div>
            <div
                class="graph-palette-item graph-palette-action {{ $canEdit ? '' : 'muted' }}"
                @if($canEdit) data-builder-type="action" role="button" tabindex="0" title="افزودن مرحلهٔ اقدام" @endif
            >
                <span class="palette-symbol action">↗</span><span><strong>اقدام</strong><small>عملیات مسئول‌دار</small></span>
            </div>
            <div
                class="graph-palette-item graph-palette-action {{ $canEdit ? '' : 'muted' }}"
                @if($canEdit) id="graph-add-join" data-node-url="{{ route('workflows.graph.nodes.store', $workflow) }}" role="button" tabindex="0" title="افزودن گره اتصال مسیرها" @endif
            >
                <span class="palette-symbol condition">⑂</span><span><strong>اتصال مسیرها</strong><small>گردآوری چند شاخه (Join)</small></span>
            </div>
            <div class="graph-palette-item muted"><span class="palette-symbol condition">◇</span><span><strong>شاخه شرطی</strong><small>در مرحلهٔ اجرای گراف فعال می‌شود</small></span></div>
            <div class="graph-palette-item muted"><span class="palette-symbol notification">⌁</span><span><strong>اعلان / زمان‌بند</strong><small>در مرحلهٔ اجرای گراف فعال می‌شود</small></span></div>
            <div class="graph-palette-divider"></div>
            <p>برای افزودن «تأیید» یا «اقدام» روی آن بزنید. برای اتصال، دایرهٔ خروجی یک گره را بزنید و سپس دایرهٔ ورودی گره مقصد را انتخاب کنید. روی خط اتصال بزنید تا شاخه (transition_key)، برچسب دکمهٔ تأیید، شرط عبور خودکار و حذف آن را تنظیم کنید.</p>
            <p class="mb-0">گره اتصال مسیرها چند شاخه را به هم می‌رساند؛ شاخهٔ شرطی و اعلان همچنان پس از تکمیل موتور اجرای گراف فعال می‌شوند تا درخواست‌های جاری بی‌خطر بمانند.</p>
        </aside>

        <div class="workflow-graph-viewport" id="workflow-graph-viewport">
            <div
                class="workflow-graph-world"
                id="workflow-graph-canvas"
                data-layout-url="{{ route('workflows.graph.layout', $workflow) }}"
                data-edge-url="{{ route('workflows.graph.edges.connect', $workflow) }}"
                data-edge-base-url="{{ url('/workflows/'.$workflow->id.'/graph/edges') }}"
                data-can-edit="{{ $canEdit ? '1' : '0' }}"
                data-node-url="{{ route('workflows.graph.nodes.store', $workflow) }}"
                data-initial-x="{{ $viewport['x'] ?? 0 }}"
                data-initial-y="{{ $viewport['y'] ?? 0 }}"
                data-initial-zoom="{{ $viewport['zoom'] ?? 1 }}"
            >
                <svg class="workflow-graph-edges" id="workflow-graph-edges" aria-hidden="true">
                    <defs>
                        <marker id="workflow-graph-arrow" markerWidth="10" markerHeight="10" refX="8" refY="5" orient="auto">
                            <path d="M0,0 L10,5 L0,10 z" fill="#5f7592"></path>
                        </marker>
                        <marker id="workflow-graph-return-arrow" markerWidth="10" markerHeight="10" refX="8" refY="5" orient="auto">
                            <path d="M0,0 L10,5 L0,10 z" fill="#f59e0b"></path>
                        </marker>
                    </defs>
                    @foreach($graphReturnEdges as $returnEdge)
                        <path class="workflow-graph-return-edge" data-return-source="{{ $returnEdge['source'] }}" data-return-target="{{ $returnEdge['target'] }}"><title>{{ $returnEdge['label'] }}</title></path>
                    @endforeach
                    @foreach($graphEdges as $edge)
                        <path class="workflow-graph-edge" data-edge-id="{{ $edge->id }}" data-source="{{ $edge->source_node_id }}" data-target="{{ $edge->target_node_id }}" data-label="{{ $edge->label }}" data-edge-label="{{ $edge->label }}" data-transition-key="{{ $edge->transition_key }}" data-conditions="{{ $edge->conditions ? json_encode($edge->conditions, JSON_UNESCAPED_UNICODE) : '' }}"></path><path class="workflow-graph-edge-hit" data-hit-for="{{ $edge->id }}"></path>
                    @endforeach
                </svg>

                @foreach($graphNodes as $node)
                    @php
                        $step = $node->workflowStep;
                        $meta = $stepTypes[$node->node_type] ?? ['label' => $node->node_type, 'icon' => '•', 'class' => 'condition'];
                        $isTerminal = in_array($node->node_type, ['start', 'end'], true);
                    @endphp
                    @if($isTerminal)
                        <div
                            class="workflow-graph-node graph-terminal-node {{ $node->node_type }}"
                            data-graph-node-id="{{ $node->id }}"
                            data-node-type="{{ $node->node_type }}"
                            style="left: {{ $node->position_x }}px; top: {{ $node->position_y }}px;"
                        >
                            @if($node->node_type === 'start')<span class="graph-port graph-port-out"></span>@else<span class="graph-port graph-port-in"></span>@endif
                            <span>{{ $node->node_type === 'start' ? 'شروع' : 'پایان' }}</span>
                            <small>{{ $node->label }}</small>
                        </div>
                    @elseif($node->node_type === 'join')
                        <div
                            class="workflow-graph-node graph-terminal-node join"
                            data-graph-node-id="{{ $node->id }}"
                            data-node-type="join"
                            style="left: {{ $node->position_x }}px; top: {{ $node->position_y }}px;"
                        >
                            <span class="graph-port graph-port-in"></span>
                            <span class="graph-port graph-port-out"></span>
                            <span>اتصال مسیرها</span>
                            <small>{{ ($node->configuration['join_policy'] ?? 'all') === 'all' ? 'همهٔ مسیرها' : 'هر یک از مسیرها' }}</small>
                        </div>
                    @elseif($step !== null)
                        <button
                            type="button"
                            class="workflow-graph-node graph-business-node workflow-step-card {{ $step->is_active ? '' : 'inactive' }}"
                            data-graph-node-id="{{ $node->id }}"
                            data-node-type="{{ $node->node_type }}"
                            data-step-id="{{ $step->id }}"
                            data-name="{{ $step->name }}"
                            data-code="{{ $step->code }}"
                            data-type="{{ $step->step_type }}"
                            data-approver-type="{{ $step->approver_type }}"
                            data-approver-reference="{{ $step->approver_reference_id }}"
                            data-due-hours="{{ $step->due_hours }}"
                            data-rejection-actions="{{ implode(',', $step->settings['rejection_actions'] ?? [$step->rejection_action]) }}"
                            data-description="{{ $step->description }}"
                            data-required="{{ $step->is_required ? '1' : '0' }}"
                            data-active="{{ $step->is_active ? '1' : '0' }}"
                            style="left: {{ $node->position_x }}px; top: {{ $node->position_y }}px;"
                        >
                            <span class="graph-port graph-port-in"></span>
                            <span class="graph-port graph-port-out"></span>
                            <span class="graph-node-status {{ $step->is_active ? '' : 'off' }}"></span>
                            <span class="stage-type {{ $meta['class'] }}">{{ $meta['icon'] }}</span>
                            <span class="graph-node-copy">
                                <strong>{{ $step->name }}</strong>
                                <small>{{ $meta['label'] }} · {{ $approverTypes[$step->approver_type] ?? ($step->approver_type ?: 'بدون مسئول') }}</small>
                            </span>
                        </button>
                    @endif
                @endforeach
            </div>
            @if($canEdit)
                <div class="graph-edge-inspector d-none" id="graph-edge-inspector">
                    <div class="card shadow-sm p-3">
                        <div class="graph-edge-inspector-head" id="graph-edge-inspector-head">
                            <strong class="small">تنظیم اتصال بوم</strong>
                            <span class="graph-edge-inspector-tools">
                                <button type="button" class="graph-edge-inspector-toggle" id="graph-edge-inspector-toggle" aria-expanded="true" aria-controls="graph-edge-inspector-body" aria-label="جمع کردن پنل" title="جمع کردن">−</button>
                                <button type="button" class="btn-close" id="graph-edge-inspector-close" aria-label="بستن"></button>
                            </span>
                        </div>
                        <div class="graph-edge-tabs" role="tablist">
                            <button type="button" class="graph-edge-tab is-active" data-edge-tab="route" role="tab" aria-selected="true">مسیر</button>
                            <button type="button" class="graph-edge-tab" data-edge-tab="conditions" role="tab" aria-selected="false">شرط‌ها</button>
                        </div>
                        <div class="graph-edge-inspector-scroll" id="graph-edge-inspector-body">
                            <div data-edge-panel="route">
                                <label class="form-label small mb-1" for="graph-edge-transition">کلید شاخه (transition_key)</label>
                                <input id="graph-edge-transition" class="form-control form-control-sm" maxlength="80" placeholder="default">
                                <div class="form-text mb-2">خالی یا default = مسیر اصلی؛ برای انشعاب یک کلید انگلیسی بنویسید.</div>
                                <label class="form-label small mb-1" for="graph-edge-label">برچسب دکمهٔ تأیید</label>
                                <input id="graph-edge-label" class="form-control form-control-sm" maxlength="120" placeholder="مثلاً ارجاع به کارشناس">
                            </div>
                            <div data-edge-panel="conditions" class="d-none">
                                <div class="form-text mb-1">شرط عبور خودکار (اختیاری)</div>
                                <div class="graph-edge-conditions" id="graph-edge-conditions"></div>
                                <button type="button" class="btn btn-outline-secondary btn-sm w-100" id="graph-edge-add-condition">افزودن شرط</button>
                                <div class="form-text mb-2">اگر همهٔ شرط‌ها با context درخواست بخوانند، این شاخه بدون انتخاب دستی انتخاب می‌شود. شرطی که فیلدش خالی باشد نوشته نمی‌شود.</div>
                            </div>
                            <template id="graph-edge-condition-template">
                                <div class="graph-edge-condition border rounded-2 p-2 mb-2" data-condition-row>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="small text-muted">شرط</span>
                                        <button type="button" class="btn-close graph-edge-condition-remove" aria-label="حذف شرط"></button>
                                    </div>
                                    <input class="form-control form-control-sm mt-1" data-condition-field maxlength="120" placeholder="فیلد context، مثلاً amount" aria-label="فیلد context">
                                    <div class="row g-2 mt-1">
                                        <div class="col-6">
                                            <select class="form-select form-select-sm" data-condition-operator aria-label="عملگر شرط">
                                                <option value="equals">برابر</option>
                                                <option value="not_equals">نابرابر</option>
                                                <option value="greater_than">بزرگ‌تر از</option>
                                                <option value="greater_than_or_equal">بزرگ‌تر یا برابر</option>
                                                <option value="less_than">کوچک‌تر از</option>
                                                <option value="less_than_or_equal">کوچک‌تر یا برابر</option>
                                                <option value="exists">مقدار دارد</option>
                                                <option value="empty">خالی است</option>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <input class="form-control form-control-sm" data-condition-value maxlength="120" placeholder="مقدار" aria-label="مقدار شرط">
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                        <div class="graph-edge-inspector-actions">
                                <button type="button" class="btn btn-primary btn-sm" id="graph-edge-save">ذخیره</button>
                                <button type="button" class="btn btn-outline-danger btn-sm" id="graph-edge-delete">حذف اتصال</button>
                            </div>
                    </div>
                </div>
            @endif

            @if($canEdit)
                <div class="graph-step-panel d-none" id="graph-step-panel" aria-label="تنظیم مرحله">
                    <div class="card shadow-sm p-3">
                        <div class="graph-step-panel-head" id="graph-step-panel-head">
                            <strong class="small" id="graph-step-panel-title">تنظیم مرحله</strong>
                            <span class="graph-step-panel-dirty d-none" id="graph-step-panel-dirty" role="status" title="تغییرات ذخیره نشده است">ذخیره نشده</span>
                            <span class="graph-edge-inspector-tools">
                                <button type="button" class="graph-edge-inspector-toggle" id="graph-step-panel-toggle" aria-expanded="true" aria-controls="graph-step-panel-body" aria-label="جمع کردن پنل" title="جمع کردن">−</button>
                                <button type="button" class="btn-close" id="graph-step-panel-close" aria-label="بستن"></button>
                            </span>
                        </div>
                        <div class="graph-step-panel-scroll" id="graph-step-panel-body">
                            <div class="graph-step-panel-draft d-none" id="graph-step-panel-draft" role="status">
                                <span>پیش‌نویس ذخیره‌شده بازیابی شد.</span>
                                <button type="button" class="btn btn-link btn-sm p-0 align-baseline" id="graph-step-panel-draft-discard">دور انداختن</button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            <div class="graph-minimap" aria-hidden="true"><span>نمای بوم</span><i></i></div>
        </div>
    </div>
</section>
