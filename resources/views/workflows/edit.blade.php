@extends('layouts.app')

@section('title', 'طراحی گردش‌کار')

@section('content')
@php
    $currentUser = auth()->user();
    $canEdit = $currentUser->isSuperAdmin() || $currentUser->hasPermission('workflows.edit');
    $processTypes = [
        'asset_request' => 'درخواست اموال / کالا',
        'asset_delivery' => 'تحویل اموال',
        'asset_transfer' => 'جابه‌جایی اموال',
        'asset_return' => 'بازگشت اموال',
        'asset_disposal' => 'اسقاط / خروج اموال',
        'asset_repair' => 'تعمیر و نگهداری',
        'inventory_request' => 'درخواست از انبار',
        'custom' => 'فرآیند سفارشی',
    ];
    $stepTypes = [
        'approval' => ['label' => 'تأیید', 'icon' => '✓', 'class' => 'approval'],
        'action' => ['label' => 'اقدام', 'icon' => '↗', 'class' => 'action'],
        'notification' => ['label' => 'اعلان داخلی خودکار', 'icon' => '⌁', 'class' => 'notification'],
        'condition' => ['label' => 'کنترل خودکار', 'icon' => '?', 'class' => 'condition'],
    ];
    $newStepTypes = [
        'approval' => $stepTypes['approval'],
        'action' => $stepTypes['action'],
    ];
    $approverTypes = [
        'direct_manager' => 'مدیر مستقیم درخواست‌کننده',
        'department_manager' => 'مدیر واحد سازمانی',
        'asset_manager' => 'مسئول اموال',
        'warehouse_manager' => 'مسئول انبار',
        'employee' => 'پرسنل مشخص',
        'role' => 'نقش مشخص',
        'requester' => 'خود درخواست‌کننده',
        'system' => 'سیستم',
    ];
    $rejectionActions = ['terminate' => 'پایان فرآیند', 'return_previous' => 'بازگشت به مرحلهٔ قبل', 'return_first' => 'بازگشت به مرحلهٔ اول', 'return_choose' => 'انتخاب مرحله', 'return_requester' => 'بازگشت به درخواست‌کننده'];
    $statusLabels = ['pending' => 'در حال اقدام', 'completed' => 'تکمیل‌شده', 'rejected' => 'ردشده', 'cancelled' => 'لغوشده'];
    $activeSteps = $workflow->steps->where('is_active', true);
    $manualWithoutOwner = $activeSteps
        ->whereIn('step_type', ['approval', 'action'])
        ->filter(fn ($step) => empty($step->approver_type) || ($step->step_type === 'approval' && $step->approver_type === 'system'))
        ->count();
    $isReady = $designReadiness['ready'];
    $suggestions = [
        ['label' => 'تأیید مدیر مستقیم', 'type' => 'approval', 'approver' => 'direct_manager', 'name' => 'تأیید مدیر مستقیم'],
        ['label' => 'کنترل مسئول اموال', 'type' => 'approval', 'approver' => 'asset_manager', 'name' => 'کنترل مسئول اموال'],
        ['label' => 'اقدام مسئول اموال', 'type' => 'action', 'approver' => 'asset_manager', 'name' => 'اقدام مسئول اموال'],
    ];
@endphp

<style>
.workflow-designer{--wf-surface:#111c2d;--wf-soft:#17243a;--wf-line:rgba(148,163,184,.23);--wf-text:#ecf4ff;--wf-muted:#9db0c9;--wf-primary:#38bdf8;color:var(--wf-text)}
.studio-hero,.studio-card{border:1px solid var(--wf-line);border-radius:22px;background:var(--wf-surface);box-shadow:0 18px 42px rgba(2,6,23,.14)}
.studio-hero{padding:26px;background:radial-gradient(circle at 90% 0,rgba(56,189,248,.24),transparent 31%),linear-gradient(125deg,#152742,#0f172a 72%)}
.studio-kicker{color:#7dd3fc;font-size:11px;font-weight:800;letter-spacing:.09em}.studio-title{margin:5px 0;font-size:clamp(1.65rem,3vw,2.3rem);font-weight:900}.studio-description{color:#bfd0e5;margin:0;max-width:760px}.studio-tag{display:inline-flex;gap:6px;align-items:center;border:1px solid var(--wf-line);background:rgba(15,23,42,.52);color:#dbeafe;padding:7px 10px;border-radius:999px;font-size:11px}.studio-tag.live{color:#bbf7d0;border-color:rgba(52,211,153,.45);background:rgba(6,78,59,.24)}.studio-tag.warn{color:#fde68a;border-color:rgba(251,191,36,.42);background:rgba(120,53,15,.19)}
.studio-nav{display:flex;gap:8px;flex-wrap:wrap}.studio-nav button{background:transparent;color:var(--wf-muted);border:1px solid var(--wf-line);border-radius:10px;padding:8px 11px;font-size:12px}.studio-nav button.active{color:#e0f2fe;border-color:rgba(56,189,248,.75);background:rgba(14,116,144,.22)}
.metric{min-height:116px;padding:17px}.metric-label{color:var(--wf-muted);font-size:12px}.metric-value{margin:7px 0 3px;font-size:1.65rem;font-weight:900;line-height:1.15}.metric-detail{color:#9db0c9;font-size:11px}.readiness{display:flex;align-items:center;gap:11px;padding:14px 16px;border-radius:16px;border:1px solid rgba(52,211,153,.33);background:rgba(6,78,59,.16)}.readiness.not-ready{border-color:rgba(251,191,36,.38);background:rgba(120,53,15,.14)}.readiness-icon{width:33px;height:33px;flex:0 0 auto;display:grid;place-items:center;border-radius:11px;color:#052e2b;background:#5eead4;font-weight:900}.readiness.not-ready .readiness-icon{color:#422006;background:#fde68a}
.designer-layout{display:grid;grid-template-columns:minmax(0,1fr) 320px;gap:16px;align-items:start}.card-heading{padding:17px 18px;border-bottom:1px solid var(--wf-line);display:flex;align-items:center;justify-content:space-between;gap:12px}.card-heading h2{font-size:15px;margin:0;font-weight:800}.card-heading p{color:var(--wf-muted);font-size:11px;margin:3px 0 0}.quick-start{padding:16px 18px;border-bottom:1px solid var(--wf-line);background:rgba(15,23,42,.3)}.quick-start-title{font-size:12px;color:#dbeafe;font-weight:750;margin-bottom:9px}.suggestion-chip{border:1px solid var(--wf-line);border-radius:999px;padding:8px 10px;background:#17243a;color:#dbeafe;font-size:11px;transition:.15s ease}.suggestion-chip:hover{transform:translateY(-1px);border-color:var(--wf-primary);color:#e0f2fe}
.node-list{padding:14px;display:grid;gap:10px}.stage-row{display:grid;grid-template-columns:44px minmax(0,1fr) auto;gap:12px;align-items:center;padding:13px;border:1px solid var(--wf-line);border-radius:16px;background:linear-gradient(110deg,rgba(23,36,58,.88),rgba(15,23,42,.82));transition:.16s ease}.stage-row:hover,.stage-row.selected{border-color:rgba(56,189,248,.7);box-shadow:0 0 0 3px rgba(56,189,248,.1)}.stage-row.inactive{opacity:.58}.stage-order{width:34px;height:34px;border-radius:11px;display:grid;place-items:center;background:#0b1220;color:#b8c8dc;font-size:12px;font-weight:800}.stage-title{color:#f8fbff;font-size:13px;font-weight:800;line-height:1.7}.stage-detail{margin-top:3px;color:var(--wf-muted);font-size:11px;line-height:1.7}.stage-type{display:inline-grid;place-items:center;min-width:29px;height:29px;margin-left:7px;border-radius:9px;font-weight:900}.approval{background:rgba(59,130,246,.18);color:#93c5fd}.action{background:rgba(34,197,94,.18);color:#86efac}.notification{background:rgba(168,85,247,.2);color:#d8b4fe}.condition{background:rgba(245,158,11,.18);color:#fde68a}.stage-actions{display:flex;gap:5px;align-items:center}.stage-actions button{min-width:30px;height:30px;padding:0 7px;border:1px solid var(--wf-line);border-radius:8px;background:rgba(15,23,42,.65);color:#d8e6f7;font-size:13px}.stage-actions button:hover{border-color:var(--wf-primary);color:#7dd3fc}.stage-actions .danger:hover{border-color:#fb7185;color:#fecdd3}
.graph-toolbar{display:flex;justify-content:space-between;gap:12px;align-items:center;padding:12px 15px;border-bottom:1px solid rgba(255,255,255,.1);background:rgba(15,23,42,.55);backdrop-filter:blur(12px)}.graph-toolbar-group{display:grid;gap:2px}.graph-toolbar-label{font-size:12px;color:#e0f2fe;font-weight:800}.graph-toolbar-note{font-size:10px;color:var(--wf-muted)}.graph-toolbar-actions{display:flex;align-items:center;gap:6px;flex-wrap:wrap}.graph-tool{min-width:33px;height:31px;border:1px solid var(--wf-line);border-radius:8px;background:#101d31;color:#dbeafe;font-size:12px}.graph-tool:hover{border-color:var(--wf-primary);color:#7dd3fc}.graph-save-state{font-size:10px;color:#94a3b8}.graph-save-state.dirty{color:#fde68a}.graph-studio-shell{display:grid;grid-template-columns:225px minmax(0,1fr);min-height:575px}.graph-palette{padding:16px 12px;border-left:1px solid var(--wf-line);background:rgba(9,18,32,.72)}.graph-palette-title{font-size:12px;font-weight:800;color:#e0f2fe;margin-bottom:12px}.graph-palette-item{display:flex;align-items:center;gap:8px;width:100%;padding:9px 7px;border:0;border-radius:10px;background:transparent;text-align:right;color:inherit}.graph-palette-action{cursor:pointer}.graph-palette-action:focus-visible{outline:2px solid #38bdf8;outline-offset:2px}.graph-palette-item:hover{background:rgba(30,41,59,.65)}.graph-palette-item.muted{opacity:.55}.graph-palette-item strong,.graph-palette-item small{display:block}.graph-palette-item strong{font-size:11px;color:#dbeafe}.graph-palette-item small{font-size:9px;color:var(--wf-muted);margin-top:2px}.palette-symbol{display:grid;place-items:center;width:28px;height:28px;border-radius:9px;font-size:13px;font-weight:900}.start-symbol{background:rgba(16,185,129,.18);color:#6ee7b7}.graph-palette p{font-size:10px;line-height:1.8;color:#8496ae;margin:11px 4px}.graph-palette-divider{height:1px;background:var(--wf-line);margin:11px 2px}.workflow-graph-viewport{position:relative;min-width:0;overflow:hidden;cursor:grab;background-color:#0b1525;background-image:linear-gradient(rgba(148,163,184,.085) 1px,transparent 1px),linear-gradient(90deg,rgba(148,163,184,.085) 1px,transparent 1px);background-size:24px 24px}.workflow-graph-viewport.panning{cursor:grabbing}.workflow-graph-world{position:relative;width:2100px;height:1100px;transform-origin:0 0;will-change:transform}
/* مختصات گره‌ها از چپ شمرده می‌شوند؛ کادر بوم باید LTR باشد تا مبدأ در لبهٔ چپ بیفتد و محتوا در صفحهٔ RTL به راست نلغزد. */
.workflow-graph-viewport{direction:ltr}.workflow-graph-node,.graph-edge-inspector{direction:rtl}
/* پنل تنظیم اتصال: اندازهٔ ثابت و جدا از zoom بوم؛ ارتفاع به کادر بوم و پنجره محدود می‌شود، دکمه‌ها بیرون از ناحیهٔ اسکرول می‌مانند و پنل با نوار عنوان جابه‌جا یا جمع می‌شود. */
.graph-edge-inspector{position:absolute;top:14px;right:14px;z-index:6;display:flex;width:340px;max-height:min(calc(100% - 28px),calc(100vh - 28px))}.graph-edge-inspector>.card{flex:1 1 auto;min-height:0;display:flex;flex-direction:column;overflow:hidden;background:rgba(15,23,42,.74);backdrop-filter:blur(12px);border:1px solid rgba(255,255,255,.12);border-radius:14px;box-shadow:0 18px 40px rgba(0,0,0,.55)}
.graph-edge-tabs{display:flex;gap:4px;background:rgba(11,18,32,.6);border-radius:9px;padding:3px;margin-bottom:10px}
.graph-edge-tab{flex:1;border:0;background:transparent;color:#94a3b8;font-size:12px;padding:5px;border-radius:7px}
.graph-edge-tab.is-active{background:#1e293b;color:#e2e8f0}
.graph-edge-condition{background:rgba(11,18,32,.55);border-color:rgba(255,255,255,.08)!important}.graph-edge-inspector-head{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px;cursor:grab;user-select:none;touch-action:none}.graph-edge-inspector.is-dragging .graph-edge-inspector-head{cursor:grabbing}.graph-edge-inspector-tools{display:flex;align-items:center;gap:6px}.graph-edge-inspector-toggle{display:grid;place-items:center;width:22px;height:22px;padding:0;border:1px solid var(--wf-line);border-radius:6px;background:transparent;color:#dbeafe;font-size:13px;line-height:1}.graph-edge-inspector-toggle:hover{border-color:var(--wf-primary);color:#7dd3fc}.graph-edge-inspector-scroll{flex:1 1 auto;min-height:0;overflow-y:auto;overscroll-behavior:contain}.graph-edge-conditions{max-height:210px;overflow-y:auto;overscroll-behavior:contain;padding-right:2px}.graph-edge-inspector-actions{display:flex;gap:8px;flex:0 0 auto;margin-top:10px;padding-top:10px;border-top:1px solid var(--wf-line)}.graph-edge-inspector.is-collapsed .graph-edge-inspector-scroll,.graph-edge-inspector.is-collapsed .graph-edge-inspector-actions{display:none}
/* پنل مرحله روی خود بوم: همان فرم مرحله برای ویرایش گره بدون ترک مسیر بصری، با همان رفتار کشیدن/جمع‌شدن پنل اتصال. */
.graph-step-panel{position:absolute;top:14px;left:14px;z-index:5;display:flex;width:300px;max-height:min(calc(100% - 28px),calc(100vh - 28px));direction:rtl}
.graph-step-panel>.card{flex:1 1 auto;min-height:0;display:flex;flex-direction:column;background:rgba(15,23,42,.74);backdrop-filter:blur(12px);border:1px solid rgba(255,255,255,.12);border-radius:14px;box-shadow:0 18px 40px rgba(0,0,0,.55)}
.graph-step-panel-head{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px;cursor:grab;user-select:none;touch-action:none}
.graph-step-panel.is-dragging .graph-step-panel-head{cursor:grabbing}
.graph-step-panel-scroll{flex:1 1 auto;min-height:0;overflow-y:auto;overscroll-behavior:contain}
.graph-step-panel.is-collapsed .graph-step-panel-scroll{display:none}
.graph-step-panel-dirty{padding:1px 7px;border:1px solid rgba(251,191,36,.55);border-radius:999px;background:rgba(120,53,15,.28);color:#fde68a;font-size:9.5px;font-weight:700;white-space:nowrap}
.graph-step-panel-draft{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px;padding:6px 8px;border:1px solid rgba(251,191,36,.5);border-radius:8px;background:rgba(120,53,15,.24);color:#fde68a;font-size:10.5px}
.graph-step-panel-draft .btn-link{color:#fde68a;font-size:10.5px;text-decoration:underline}
.graph-step-panel label{color:#cbd5e1;margin-bottom:5px;font-size:11px}
.graph-step-panel .form-control,.graph-step-panel .form-select{background:#0d1829;border-color:#334155;color:#f8fafc;font-size:12px}
.graph-step-panel .form-control:focus,.graph-step-panel .form-select:focus{border-color:var(--wf-primary);box-shadow:0 0 0 .2rem rgba(56,189,248,.12)}
.workflow-graph-node.selected{outline:2px solid #38bdf8;outline-offset:4px}.workflow-graph-edges{position:absolute;inset:0;width:100%;height:100%;overflow:visible;pointer-events:none}.workflow-graph-edge{fill:none;stroke:#607692;stroke-width:2.2;marker-end:url(#workflow-graph-arrow)}.workflow-graph-node{position:absolute;z-index:2;user-select:none}.graph-terminal-node{width:94px;min-height:94px;display:grid;align-content:center;justify-items:center;padding:10px;border:3px solid;border-radius:50%;background:rgba(12,23,40,.62);backdrop-filter:blur(10px);box-shadow:0 14px 30px rgba(0,0,0,.35);font-size:11px;font-weight:900}.graph-terminal-node small{display:block;max-width:67px;margin-top:4px;text-align:center;color:#93a4b9;font-size:8px;font-weight:500;line-height:1.35}.graph-terminal-node.start{border-color:#34d399;color:#a7f3d0}.graph-terminal-node.end{border-color:#fb7185;color:#fecdd3}.graph-business-node{width:212px;min-height:112px;padding:14px 17px;border:1px solid rgba(255,255,255,.13);border-radius:14px;text-align:right;color:#edf6ff;background:rgba(23,37,58,.62);backdrop-filter:blur(10px);box-shadow:0 14px 30px rgba(0,0,0,.35);cursor:grab;transition:border-color .15s,box-shadow .15s}.graph-business-node:hover,.graph-business-node.selected{border-color:#38bdf8;box-shadow:0 0 0 3px rgba(56,189,248,.16),0 14px 31px rgba(0,0,0,.32)}.graph-business-node.dragging{cursor:grabbing;opacity:.78}.graph-business-node.inactive{opacity:.55}.graph-node-copy{display:block;padding-left:5px}.graph-node-copy strong{display:block;font-size:12px;line-height:1.65}.graph-node-copy small{display:block;margin-top:5px;color:var(--wf-muted);font-size:9.5px;line-height:1.6}.graph-node-status{position:absolute;left:12px;top:12px;width:8px;height:8px;border-radius:50%;background:#34d399}.graph-node-status.off{background:#64748b}.graph-port{position:absolute;top:50%;width:11px;height:11px;border:2px solid #7dd3fc;border-radius:50%;background:#0d1728;transform:translateY(-50%);opacity:.85}.graph-port-in{right:-6px}.graph-port-out{left:-6px}.graph-minimap{position:absolute;left:13px;bottom:13px;width:130px;height:82px;padding:8px;border:1px solid rgba(148,163,184,.4);border-radius:9px;background:rgba(10,19,33,.85);box-shadow:0 8px 18px rgba(0,0,0,.25)}.graph-minimap span{font-size:9px;color:#a7b8cd}.graph-minimap i{display:block;height:45px;margin-top:6px;border:1px solid rgba(56,189,248,.32);background:linear-gradient(135deg,transparent 43%,rgba(56,189,248,.55) 44%,rgba(56,189,248,.55) 56%,transparent 57%)}
.inspector{position:sticky;top:12px}.inspector-content{padding:16px}.inspector-empty{color:var(--wf-muted);text-align:center;padding:38px 12px;font-size:12px;line-height:2}.inspector label,.builder-modal label{color:#cbd5e1;margin-bottom:5px;font-size:11px}.inspector .form-control,.inspector .form-select,.builder-modal .form-control,.builder-modal .form-select{background:#0d1829;border-color:#334155;color:#f8fafc;font-size:12px}.inspector .form-control:focus,.inspector .form-select:focus,.builder-modal .form-control:focus,.builder-modal .form-select:focus{border-color:var(--wf-primary);box-shadow:0 0 0 .2rem rgba(56,189,248,.12)}.form-note{color:var(--wf-muted);font-size:10px;line-height:1.75}.divider{border-color:var(--wf-line)}.run-item{padding:11px 0;border-bottom:1px solid var(--wf-line)}.run-item:last-child{border-bottom:0}.run-title{color:#e2e8f0;font-size:12px;font-weight:700}.run-meta{color:var(--wf-muted);font-size:10.5px;margin-top:4px;line-height:1.7}.status-dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-left:5px}.status-pending{background:#fbbf24}.status-completed{background:#34d399}.status-rejected,.status-cancelled{background:#fb7185}.view-panel{display:none}.view-panel.active{display:block}.advanced-config summary{cursor:pointer;color:#dbeafe;font-size:12px}.advanced-config[open] summary{margin-bottom:14px}.modal-content.builder-modal{background:#111c2d;color:var(--wf-text);border:1px solid rgba(56,189,248,.36);border-radius:20px}.builder-modal .modal-header,.builder-modal .modal-footer{border-color:var(--wf-line)}.builder-stepper{display:flex;gap:7px;margin:0 0 14px}.builder-stepper span{color:var(--wf-muted);font-size:10px}.builder-stepper span.active{color:#7dd3fc;font-weight:800}.preflight-list{margin:0;padding:0;list-style:none}.preflight-list li{display:flex;gap:8px;align-items:start;padding:9px 0;border-bottom:1px solid var(--wf-line);color:#cbd5e1;font-size:11px}.preflight-list li:last-child{border-bottom:0}.check-ok{color:#6ee7b7}.check-warn{color:#fde68a}
.inspector{position:sticky;top:12px}.inspector-content{padding:16px}.inspector-empty{color:var(--wf-muted);text-align:center;padding:38px 12px;font-size:12px;line-height:2}.inspector label,.builder-modal label{color:#cbd5e1;margin-bottom:5px;font-size:11px}.inspector .form-control,.inspector .form-select,.builder-modal .form-control,.builder-modal .form-select{background:#0d1829;border-color:#334155;color:#f8fafc;font-size:12px}.inspector .form-control:focus,.inspector .form-select:focus,.builder-modal .form-control:focus,.builder-modal .form-select:focus{border-color:var(--wf-primary);box-shadow:0 0 0 .2rem rgba(56,189,248,.12)}.form-note{color:var(--wf-muted);font-size:10px;line-height:1.75}.divider{border-color:var(--wf-line)}.run-item{padding:11px 0;border-bottom:1px solid var(--wf-line)}.run-item:last-child{border-bottom:0}.run-title{color:#e2e8f0;font-size:12px;font-weight:700}.run-meta{color:var(--wf-muted);font-size:10.5px;margin-top:4px;line-height:1.7}.status-dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-left:5px}.status-pending{background:#fbbf24}.status-completed{background:#34d399}.status-rejected,.status-cancelled{background:#fb7185}.view-panel{display:none}.view-panel.active{display:block}.advanced-config summary{cursor:pointer;color:#dbeafe;font-size:12px}.advanced-config[open] summary{margin-bottom:14px}.modal-content.builder-modal{background:#111c2d;color:var(--wf-text);border:1px solid rgba(56,189,248,.36);border-radius:20px}.builder-modal .modal-header,.builder-modal .modal-footer{border-color:var(--wf-line)}.builder-stepper{display:flex;gap:7px;margin:0 0 14px}.builder-stepper span{color:var(--wf-muted);font-size:10px}.builder-stepper span.active{color:#7dd3fc;font-weight:800}.preflight-list{margin:0;padding:0;list-style:none}.preflight-list li{display:flex;gap:8px;align-items:start;padding:9px 0;border-bottom:1px solid var(--wf-line);color:#cbd5e1;font-size:11px}.preflight-list li:last-child{border-bottom:0}.check-ok{color:#6ee7b7}.check-warn{color:#fde68a}.preflight-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.preflight-box{border:1px solid var(--wf-line);border-radius:14px;padding:13px;background:rgba(15,23,42,.42)}.preflight-box h3{font-size:12px;margin:0 0 7px;color:#e0f2fe}.preflight-box ul{margin:0;padding:0;list-style:none}.preflight-box li{font-size:11px;line-height:1.8;padding:7px 0;border-bottom:1px solid var(--wf-line)}.preflight-box li:last-child{border-bottom:0}.preflight-box.blockers{border-color:rgba(248,113,113,.42)}.preflight-box.warnings{border-color:rgba(251,191,36,.4)}.publish-actions{display:flex;gap:10px;align-items:center;flex-wrap:wrap}.publish-actions .form-check{margin:0;color:#dbeafe;font-size:11px}@media(max-width:850px){.preflight-grid{grid-template-columns:1fr}}
@media(max-width:1110px){.designer-layout{grid-template-columns:1fr}.inspector{position:static}.inspector-content{display:grid;grid-template-columns:minmax(0,1fr) minmax(250px,.7fr);gap:18px}}@media(max-width:700px){.studio-hero{padding:20px!important}.stage-row{grid-template-columns:35px minmax(0,1fr)}.stage-actions{grid-column:1/-1;justify-content:flex-end}.inspector-content{display:block}.graph-studio-shell{grid-template-columns:1fr}.graph-palette{display:none}.graph-toolbar{align-items:flex-start;flex-direction:column}.workflow-graph-viewport{min-height:480px}}
</style>
<style>
/* Ports are physical connection handles, not RTL text: input is left, output is right. */
.graph-port-in{left:-6px;right:auto}.graph-port-out{right:-6px;left:auto}
.workflow-graph-edges{pointer-events:auto}.workflow-graph-return-edge{fill:none;stroke:#f59e0b;stroke-width:2;stroke-dasharray:7 5;opacity:.85;pointer-events:none}.graph-toolbar-legend{color:#f59e0b}
.workflow-graph-edge{pointer-events:stroke;cursor:pointer}.workflow-graph-edge-hit{fill:none;stroke:transparent;stroke-width:18;pointer-events:stroke;cursor:pointer}.workflow-graph-edge.selected{stroke:#38bdf8;stroke-width:3}
.workflow-graph-node.connection-source{border-color:#fbbf24!important;box-shadow:0 0 0 4px rgba(251,191,36,.2),0 14px 31px rgba(0,0,0,.32)}
.graph-validation{display:flex;align-items:flex-start;gap:10px;margin:12px 14px;padding:11px 13px;border:1px solid;border-radius:11px;background:rgba(15,23,42,.52)}
.graph-validation.ready{border-color:rgba(45,212,191,.52);color:#99f6e4}.graph-validation.not-ready{border-color:rgba(251,191,36,.58);color:#fde68a}
.graph-validation-icon{display:grid;place-items:center;flex:0 0 24px;width:24px;height:24px;border-radius:50%;background:currentColor;color:#0b1525;font-weight:900}
.graph-validation strong,.graph-validation small{display:block}.graph-validation strong{font-size:11px}.graph-validation small{margin-top:3px;font-size:10px;line-height:1.7;color:#b8c7d9}
</style>

<div class="container-fluid py-3 workflow-designer" id="workflow-designer">
    <section class="studio-hero mb-3">
        <div class="d-flex flex-wrap justify-content-between gap-3 align-items-start"><div><div class="studio-kicker">WORKFLOW STUDIO / طراحی ساده، اجرای قابل اتکا</div><h1 class="studio-title">{{ $workflow->name }}</h1><p class="studio-description">{{ $workflow->description ?: 'مراحل را به زبان ساده بسازید، مسئول هر مرحله را مشخص کنید و پیش از اجرا از آمادگی فرآیند مطمئن شوید.' }}</p></div><div class="d-flex flex-wrap gap-2 align-items-center"><span class="studio-tag" dir="ltr">{{ $workflow->code }}</span><span class="studio-tag">{{ $processTypes[$workflow->process_type] ?? $workflow->process_type }}</span><span class="studio-tag {{ $workflow->is_active ? 'live' : 'warn' }}">● {{ $workflow->is_active ? 'فعال' : 'غیرفعال' }}</span><a href="{{ route('workflows.index') }}" class="btn btn-sm btn-outline-light">بازگشت به فهرست</a></div></div>
    </section>
    <div class="row g-3 mb-3"><div class="col-6 col-lg-3"><div class="studio-card metric"><div class="metric-label">نسخهٔ طراحی</div><div class="metric-value">{{ $workflow->version }}</div><div class="metric-detail">هر تغییر، برای درخواست‌های جدید ثبت می‌شود.</div></div></div><div class="col-6 col-lg-3"><div class="studio-card metric"><div class="metric-label">مراحل فعال</div><div class="metric-value">{{ $activeSteps->count() }}</div><div class="metric-detail">از {{ $workflow->steps->count() }} مرحلهٔ تعریف‌شده</div></div></div><div class="col-6 col-lg-3"><div class="studio-card metric"><div class="metric-label">درخواست در جریان</div><div class="metric-value">{{ number_format((int) ($instanceSummary->pending ?? 0)) }}</div><div class="metric-detail">نیازمند اقدام یا پیگیری</div></div></div><div class="col-6 col-lg-3"><div class="studio-card metric"><div class="metric-label">اجرای ثبت‌شده</div><div class="metric-value">{{ number_format((int) ($instanceSummary->total ?? 0)) }}</div><div class="metric-detail">{{ number_format((int) ($instanceSummary->completed ?? 0)) }} موفق / {{ number_format((int) ($instanceSummary->rejected ?? 0)) }} ردشده</div></div></div></div>
    <section class="studio-card mb-3" id="workflow-preflight">
        <div class="card-heading">
            <div><h2>کنترل آمادگی و انتشار</h2><p>پیش از اثرگذاری روی درخواست‌های جدید، مسئول‌ها و مسیر اجرا به‌صورت واقعی بررسی می‌شوند.</p>@if($workflow->published_at)<div class="form-note mt-1">آخرین انتشار: {{ \App\Support\JalaliDate::dateTime($workflow->published_at) }} · نسخهٔ بوم: {{ (int) $workflow->graph_revision }}</div>@else<div class="form-note mt-1">هنوز منتشر نشده · نسخهٔ بوم: {{ (int) $workflow->graph_revision }}</div>@endif</div>
            <div class="publish-actions">
                @if($canEdit)
                    <form method="POST" action="{{ route('workflows.duplicate-draft', $workflow) }}">@csrf<button class="btn btn-outline-info btn-sm">کپی امن به‌صورت پیش‌نویس</button></form>
                    @if(!$workflow->is_active && $isReady)
                        <form method="POST" action="{{ route('workflows.publish', $workflow) }}" class="d-flex gap-2 align-items-center">@csrf<div class="form-check"><input class="form-check-input" type="checkbox" name="make_default" value="1" id="publish-default"><label class="form-check-label" for="publish-default">پیش‌فرض این نوع فرآیند شود</label></div><button class="btn btn-success btn-sm">انتشار برای درخواست‌های جدید</button></form>
                    @endif
                @endif
                <span class="studio-tag {{ $workflow->is_active ? 'live' : 'warn' }}">{{ $workflow->is_active ? 'نسخهٔ فعال' : 'پیش‌نویس' }}</span>
            </div>
        </div>
        <div class="p-3">
            <div class="readiness {{ $isReady ? '' : 'not-ready' }} mb-3"><span class="readiness-icon">{{ $isReady ? '✓' : '!' }}</span><div><strong>{{ $isReady ? ($workflow->is_active ? 'فرآیند منتشر و آمادهٔ اجراست.' : 'پیش‌نویس از نظر ساختار آمادهٔ انتشار است.') : 'پیش از انتشار، موارد مسدودکننده را رفع کنید.' }}</strong><div class="small mt-1 {{ $isReady ? 'text-info-emphasis' : 'text-warning' }}">@if($workflow->is_active) درخواست‌های در حال اجرا نسخهٔ زمان شروع خود را نگه می‌دارند. برای تغییر بنیادی، ابتدا یک پیش‌نویس مستقل بسازید. @elseif($isReady) پس از انتشار، فقط درخواست‌های جدید از این نسخه استفاده می‌کنند. @else انتشار تا زمان رفع موارد قرمز امکان‌پذیر نیست. @endif</div></div></div>
            <div class="preflight-grid">
                <div class="preflight-box blockers"><h3>موارد ضروری ({{ count($designReadiness['blockers']) }})</h3><ul>@forelse($designReadiness['blockers'] as $item)<li><strong>{{ $item['title'] }}</strong><br><span class="text-danger-emphasis">{{ $item['message'] }}</span></li>@empty<li class="text-success">مورد مسدودکننده‌ای پیدا نشد.</li>@endforelse</ul></div>
                <div class="preflight-box warnings"><h3>نکات قابل پیگیری ({{ count($designReadiness['warnings']) }})</h3><ul>@forelse($designReadiness['warnings'] as $item)<li><strong>{{ $item['title'] }}</strong><br><span class="text-warning">{{ $item['message'] }}</span></li>@empty<li class="text-success">هشدار اجرایی وجود ندارد.</li>@endforelse</ul></div>
                <div class="preflight-box"><h3>کنترل‌های انجام‌شده</h3><ul>@forelse($designReadiness['checks'] as $item)<li><span class="{{ $item['ok'] ? 'check-ok' : 'check-warn' }}">{{ $item['ok'] ? '✓' : '!' }}</span> <strong>{{ $item['title'] }}</strong><br>{{ $item['message'] }}</li>@empty<li>پس از افزودن مرحله، کنترل‌ها نمایش داده می‌شوند.</li>@endforelse</ul></div>
            </div>
        </div>
    </section>
    <div class="designer-layout"><main class="studio-card"><div class="card-heading"><div><h2>اجزای فرآیند</h2><p>ساخت و ویرایش در حالت فهرست ساده‌تر است؛ مسیر بصری برای مرور سریع ترتیب واقعی اجراست.</p></div><div class="d-flex gap-2 align-items-center">@if($canEdit)<button type="button" class="btn btn-primary btn-sm" id="new-stage-button">+ افزودن مرحله</button>@endif<div class="studio-nav" aria-label="انتخاب نما"><button type="button" class="view-switch active" data-view="list">فهرست مراحل</button><button type="button" class="view-switch" data-view="canvas">مسیر بصری</button></div></div></div>
        @if($canEdit)<div class="quick-start"><div class="quick-start-title">شروع سریع — یک الگو را بزنید تا فرم مرحله با مقادیر مناسب پر شود. مراحل خودکار قدیمی در اجرا ثبت و عبور می‌شوند؛ در طراحی جدید فقط تأیید و اقدامِ دارای مسئول اضافه می‌شود.</div><div class="d-flex flex-wrap gap-2">@foreach($suggestions as $suggestion)<button type="button" class="suggestion-chip quick-suggestion" data-type="{{ $suggestion['type'] }}" data-approver="{{ $suggestion['approver'] }}" data-name="{{ $suggestion['name'] }}">{{ $suggestion['label'] }}</button>@endforeach</div></div>@endif
        <section class="view-panel active" id="view-list"><div class="node-list" id="workflow-list" data-reorder-url="{{ route('workflows.steps.reorder', $workflow) }}">@forelse($workflow->steps as $step)@php $meta=$stepTypes[$step->step_type]??['label'=>$step->step_type,'icon'=>'•','class'=>'condition']; @endphp
            <article class="stage-row {{ $step->is_active ? '' : 'inactive' }} workflow-step-card" data-step-id="{{ $step->id }}" data-name="{{ $step->name }}" data-code="{{ $step->code }}" data-type="{{ $step->step_type }}" data-approver-type="{{ $step->approver_type }}" data-approver-reference="{{ $step->approver_reference_id }}" data-due-hours="{{ $step->due_hours }}" data-rejection-actions="{{ implode(',', $step->settings['rejection_actions'] ?? [$step->rejection_action]) }}" data-approval-mode="{{ $step->settings['approval_mode'] ?? 'single' }}" data-description="{{ $step->description }}" data-required="{{ $step->is_required ? '1' : '0' }}" data-active="{{ $step->is_active ? '1' : '0' }}"><div class="stage-order">{{ $loop->iteration }}</div><button type="button" class="text-start border-0 bg-transparent p-0 workflow-step-select" aria-label="ویرایش {{ $step->name }}"><div class="stage-title"><span class="stage-type {{ $meta['class'] }}">{{ $meta['icon'] }}</span>{{ $step->name }}</div><div class="stage-detail">{{ $meta['label'] }} · {{ $approverTypes[$step->approver_type]??($step->approver_type?:'بدون مسئول') }} @if($step->due_hours) · مهلت: {{ number_format($step->due_hours) }} ساعت @endif @if(!$step->is_active) · غیرفعال @endif</div></button>@if($canEdit)<div class="stage-actions" aria-label="عملیات مرحله"><button type="button" class="move-step" data-direction="up" title="انتقال به مرحله قبل" aria-label="انتقال به مرحله قبل">↑</button><button type="button" class="move-step" data-direction="down" title="انتقال به مرحله بعد" aria-label="انتقال به مرحله بعد">↓</button><button type="button" class="duplicate-step" title="ساخت نسخه مشابه" aria-label="ساخت نسخه مشابه">⧉</button><button type="button" class="delete-step danger" title="حذف مرحله" aria-label="حذف مرحله">×</button></div>@endif</article>
            @empty <div class="inspector-empty"><strong class="d-block text-light mb-2">فرآیند هنوز مرحله‌ای ندارد.</strong>برای شروع، «افزودن مرحله» یا یکی از الگوهای سریع بالا را انتخاب کنید.</div>@endforelse</div></section>
        @include('workflows._graph_canvas')
    </main>
    <aside class="studio-card inspector"><div class="card-heading"><div><h2>تنظیمات مرحله</h2><p>روی هر مرحله کلیک کنید؛ فقط گزینه‌های ضروری را می‌بینید.</p></div></div><div class="inspector-content">@if($canEdit)<form id="node-inspector" class="d-none" autocomplete="off" method="POST" data-update-base="{{ url('/workflows/'.$workflow->id.'/steps') }}">@csrf @method('PUT')<div class="d-flex align-items-center gap-2 mb-3"><span id="inspector-icon" class="stage-type approval">✓</span><strong id="inspector-heading" class="small"></strong></div><div class="mb-2"><label for="inspector-name">نام مرحله</label><input id="inspector-name" name="name" class="form-control" required maxlength="255"></div><div class="mb-2"><label for="inspector-type">نوع کار</label><select id="inspector-type" name="step_type" class="form-select">@foreach($stepTypes as $value=>$meta)<option value="{{ $value }}">{{ $meta['label'] }}</option>@endforeach</select></div><div class="mb-2"><label for="inspector-approver-type">چه کسی مسئول است؟</label><select id="inspector-approver-type" name="approver_type" class="form-select approver-type"><option value="">نیازی به مسئول ندارد</option>@foreach($approverTypes as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div><div class="mb-2 approver-reference-wrap d-none"><label class="reference-label">پرسنل مسئول مرحله</label><input class="form-control form-control-sm mb-2 employee-search" placeholder="جست‌وجو در نام یا کد پرسنلی"><select class="form-select employee-reference"><option value="">انتخاب پرسنل</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->display_name }}{{ $employee->personnel_code ? ' | '.$employee->personnel_code : '' }}</option>@endforeach</select><select class="form-select role-reference d-none mt-2"><option value="">انتخاب نقش</option>@foreach($roles as $role)<option value="{{ $role->id }}">{{ $role->name }}</option>@endforeach</select><input type="hidden" name="approver_reference_id" class="approver-reference-id"></div><div class="mb-2"><label for="inspector-approval-mode">حالت تأیید نقش</label><select id="inspector-approval-mode" name="approval_mode" class="form-select"><option value="single">یک تأییدکنندهٔ مشخص (رفتار فعلی)</option><option value="role_queue">صف نقش — هر یک از دارندگان کار را برمی‌دارد</option><option value="role_all">همهٔ دارندگان فعال نقش (امضای چندگانه)</option></select><div class="form-note mt-1">فقط برای مسئول «نقش مشخص» اثر دارد؛ صف نقش یعنی هر دارندهٔ نقش کار را می‌بیند و یکی آن را برمی‌دارد.</div></div><div class="row g-2"><div class="col-6"><label for="inspector-due">مهلت (ساعت)</label><input id="inspector-due" name="due_hours" type="number" min="1" max="8760" class="form-control"></div><div class="col-12"><label>در صورت رد (چند گزینه مجاز است)</label><div class="d-flex flex-wrap gap-3">@foreach($rejectionActions as $value=>$label)<label class="form-check mb-0"><input type="checkbox" class="form-check-input" name="rejection_actions[]" value="{{ $value }}"> {{ $label }}</label>@endforeach</div><div class="form-note mt-1">تأییدکننده هنگام رد، یکی از گزینه‌های تیک‌خورده را انتخاب می‌کند.</div></div></div><details class="mt-3"><summary class="form-note">گزینه‌های پیشرفته</summary><div class="pt-2"><label for="inspector-code">کد سیستمی مرحله</label><input id="inspector-code" name="code" class="form-control" required maxlength="100" dir="ltr"><div class="form-note mt-1">معمولاً نیازی به تغییر این کد نیست.</div><div class="mt-2"><label for="inspector-description">توضیح</label><textarea id="inspector-description" name="description" class="form-control" rows="2" maxlength="2000"></textarea></div><div class="d-flex gap-3 mt-2"><div class="form-check"><input id="inspector-required" name="is_required" value="1" class="form-check-input" type="checkbox"><label class="form-check-label" for="inspector-required">اجباری</label></div><div class="form-check"><input id="inspector-active" name="is_active" value="1" class="form-check-input" type="checkbox"><label class="form-check-label" for="inspector-active">فعال</label></div></div></div></details><button class="btn btn-primary btn-sm w-100 mt-3">ذخیرهٔ این مرحله</button></form><div id="inspector-empty" class="inspector-empty">یک مرحله را از فهرست یا مسیر بصری انتخاب کنید.<br>تنظیمات آن همین‌جا و بدون خروج از صفحه باز می‌شود.</div>@else <div class="inspector-empty">برای مشاهدهٔ جزئیات، یک مرحله را انتخاب کنید. امکان ویرایش برای حساب شما فعال نیست.</div>@endif
        <div class="inspector-side"><hr class="divider my-3"><strong class="small">آخرین اجراها</strong>@forelse($recentInstances as $instance)<div class="run-item"><div class="run-title"><span class="status-dot status-{{ $instance->status }}"></span>{{ $statusLabels[$instance->status]??$instance->status }}</div><div class="run-meta">{{ $instance->currentStep?->name??($instance->completed_at?'با موفقیت پایان یافت':'بدون مرحلهٔ جاری') }}<br>{{ \App\Support\JalaliDate::dateTime($instance->started_at) }}</div></div>@empty <div class="run-item run-meta">هنوز اجرایی برای این گردش‌کار ثبت نشده است.</div>@endforelse<hr class="divider my-3"><strong class="small">خلاصهٔ آمادگی</strong><ul class="preflight-list mt-2"><li><span class="{{ $isReady?'check-ok':'check-warn' }}">{{ $isReady?'✓':'!' }}</span>{{ $isReady?'طراحی برای انتشار آماده است.':'موارد ضروریِ انتشار هنوز باقی مانده است.' }}</li><li><span class="{{ count($designReadiness['warnings'])===0?'check-ok':'check-warn' }}">{{ count($designReadiness['warnings'])===0?'✓':'!' }}</span>{{ count($designReadiness['warnings'])===0?'هشدار اجرایی وجود ندارد.':count($designReadiness['warnings']).' نکتهٔ قابل پیگیری ثبت شده است.' }}</li><li><a class="link-info" href="#workflow-preflight">نمایش کنترل کامل و راهنمای رفع موارد</a></li></ul></div>
    </div></aside></div>
    <details class="studio-card advanced-config mt-3"><summary class="p-3">تنظیمات پایهٔ گردش‌کار (نام، نوع فرآیند و نسخه)</summary><div class="p-3 pt-0"><form method="POST" action="{{ route('workflows.update',$workflow) }}">@csrf @method('PUT') @include('workflows._form')<button class="btn btn-outline-info mt-2" {{ $canEdit?'':'disabled' }}>ذخیرهٔ تنظیمات پایه</button></form></div></details>
</div>

@if($canEdit)
<div class="modal fade" id="stage-builder-modal" tabindex="-1" aria-labelledby="stage-builder-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content builder-modal"><form id="stage-builder-form" method="POST" action="{{ route('workflows.steps.store',$workflow) }}">@csrf<div class="modal-header"><div><h5 class="modal-title" id="stage-builder-title">افزودن مرحلهٔ جدید</h5><div class="builder-stepper"><span class="active">۱. چه کاری؟</span><span>←</span><span class="active">۲. مسئول آن کیست؟</span><span>←</span><span>۳. ذخیره</span></div></div><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="بستن"></button></div><div class="modal-body"><div class="mb-3"><label for="builder-name">نام مرحله</label><input id="builder-name" name="name" class="form-control" required maxlength="255" placeholder="مثلاً تأیید مدیر مستقیم"></div><div class="mb-3"><label for="builder-type">در این مرحله چه اتفاقی می‌افتد؟</label><select id="builder-type" name="step_type" class="form-select">@foreach($newStepTypes as $value=>$meta)<option value="{{ $value }}">{{ $meta['label'] }}</option>@endforeach</select></div><div class="mb-3"><label for="builder-approver-type">مسئول مرحله</label><select id="builder-approver-type" name="approver_type" class="form-select approver-type"><option value="">بدون مسئول</option>@foreach($approverTypes as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select><div class="form-note mt-1" id="builder-approver-hint">برای مرحلهٔ تأیید یا اقدام، مسئول را مشخص کنید.</div></div><div class="mb-3 approver-reference-wrap d-none"><label class="reference-label">پرسنل مسئول مرحله</label><input class="form-control form-control-sm mb-2 employee-search" placeholder="جست‌وجو در نام یا کد پرسنلی"><select class="form-select employee-reference"><option value="">انتخاب پرسنل</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->display_name }}{{ $employee->personnel_code ? ' | '.$employee->personnel_code : '' }}</option>@endforeach</select><select class="form-select role-reference d-none mt-2"><option value="">انتخاب نقش</option>@foreach($roles as $role)<option value="{{ $role->id }}">{{ $role->name }}</option>@endforeach</select><input type="hidden" name="approver_reference_id" class="approver-reference-id"></div><div class="mb-2"><label for="builder-approval-mode">حالت تأیید نقش</label><select id="builder-approval-mode" name="approval_mode" class="form-select"><option value="single">یک تأییدکنندهٔ مشخص (رفتار فعلی)</option><option value="role_queue">صف نقش — هر یک از دارندگان کار را برمی‌دارد</option><option value="role_all">همهٔ دارندگان فعال نقش (امضای چندگانه)</option></select><div class="form-note mt-1">فقط برای مسئول «نقش مشخص» اثر دارد؛ صف نقش یعنی هر دارندهٔ نقش کار را می‌بیند و یکی آن را برمی‌دارد.</div></div><div class="mb-2"><label for="builder-warehouse-priority">اولویت انتخاب انباردار سایت</label><select id="builder-warehouse-priority" name="warehouse_priority" class="form-select"><option value="first_active">اولین کاربر دارای دسترسی (رفتار فعلی)</option><option value="manager_first">اول انباردار ارشد، سپس سرپرست انبار</option></select><div class="form-note mt-1">فقط برای مرحلهٔ انبار سایت اثر دارد.</div></div><div class="row g-2"><div class="col-6"><label for="builder-due">مهلت (ساعت)</label><input id="builder-due" name="due_hours" type="number" min="1" max="8760" class="form-control" placeholder="مثلاً ۲۴"></div><div class="col-12"><label>در صورت رد (چند گزینه مجاز است)</label><div class="d-flex flex-wrap gap-3">@foreach($rejectionActions as $value=>$label)<label class="form-check mb-0"><input type="checkbox" class="form-check-input" name="rejection_actions[]" value="{{ $value }}"> {{ $label }}</label>@endforeach</div><div class="form-note mt-1">تأییدکننده هنگام رد، یکی از گزینه‌های تیک‌خورده را انتخاب می‌کند.</div></div></div><details class="mt-3"><summary class="form-note">کد و توضیحات پیشرفته</summary><div class="pt-2"><label for="builder-code">کد مرحله</label><input id="builder-code" name="code" class="form-control" maxlength="100" dir="ltr"><div class="form-note mt-1">خودکار ساخته می‌شود؛ فقط در صورت نیاز تغییرش دهید.</div><div class="mt-2"><label for="builder-description">توضیح</label><textarea id="builder-description" name="description" class="form-control" rows="2" maxlength="2000"></textarea></div></div></details><input type="hidden" name="is_required" value="1"><input type="hidden" name="is_active" value="1"></div><div class="modal-footer"><button type="button" class="btn btn-outline-light" data-bs-dismiss="modal">انصراف</button><button class="btn btn-primary">افزودن به انتهای فرآیند</button></div></form></div></div></div>
<form id="delete-stage-form" method="POST" class="d-none">@csrf @method('DELETE')</form>
<script>
document.addEventListener('DOMContentLoaded',()=>{
 document.querySelectorAll('.employee-reference').forEach(select=>select.dataset.search='off');
 const fallbackModalElement=document.getElementById('stage-builder-modal');
 if(!window.bootstrap){window.bootstrap={Modal:class{constructor(element){this.element=element}show(){this.element.style.display='block';this.element.style.background='rgba(2,6,23,.76)';this.element.classList.add('show');this.element.setAttribute('aria-hidden','false');document.body.classList.add('modal-open')}hide(){this.element.style.display='none';this.element.style.background='';this.element.classList.remove('show');this.element.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open')}}};document.querySelectorAll('[data-bs-dismiss="modal"]').forEach(button=>button.addEventListener('click',()=>fallbackModalElement?new window.bootstrap.Modal(fallbackModalElement).hide():null));fallbackModalElement?.addEventListener('click',event=>{if(event.target===fallbackModalElement)new window.bootstrap.Modal(fallbackModalElement).hide()})}
 const typeMeta=@json($stepTypes),csrf=document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'),list=document.getElementById('workflow-list'),canvas=document.getElementById('workflow-canvas'),inspector=document.getElementById('node-inspector'),inspectorEmpty=document.getElementById('inspector-empty'),builder=document.getElementById('stage-builder-form'),modalElement=document.getElementById('stage-builder-modal'),modal=window.bootstrap&&modalElement?new bootstrap.Modal(modalElement):null,employeeReferenceTypes=['employee','department_manager','asset_manager','warehouse_manager'];
 const autoCode=type=>`${(type||'STEP').toUpperCase()}-${Date.now().toString().slice(-8)}`;
 function filterEmployees(input){const select=input.closest('.approver-reference-wrap')?.querySelector('.employee-reference');if(!select)return;const needle=input.value.trim().toLocaleLowerCase('fa-IR');Array.from(select.options).forEach((option,index)=>option.hidden=index>0&&!option.textContent.toLocaleLowerCase('fa-IR').includes(needle))}
 function configureApprover(scope,value=undefined,reference=''){if(!scope)return;const type=scope.querySelector('.approver-type'),wrapper=scope.querySelector('.approver-reference-wrap'),employee=scope.querySelector('.employee-reference'),role=scope.querySelector('.role-reference'),hidden=scope.querySelector('.approver-reference-id'),label=scope.querySelector('.reference-label'),hint=scope.querySelector('#builder-approver-hint');if(!type||!hidden)return;if(value!==undefined)type.value=value||'';const current=type.value;wrapper?.classList.add('d-none');employee?.classList.add('d-none');role?.classList.add('d-none');hidden.value='';if(employeeReferenceTypes.includes(current)){wrapper?.classList.remove('d-none');employee?.classList.remove('d-none');if(employee)employee.value=reference||'';hidden.value=reference||'';if(label)label.textContent='پرسنل مسئول مرحله'}if(current==='role'){wrapper?.classList.remove('d-none');role?.classList.remove('d-none');if(role)role.value=reference||'';hidden.value=reference||'';if(label)label.textContent='نقش مسئول مرحله'}if(hint)hint.textContent=current?'مسئول مرحله را می‌توانید بعداً هم تغییر دهید.':'برای مرحلهٔ تأیید، مسئول را مشخص کنید.'}
 const stepPanel=document.getElementById('graph-step-panel'),stepPanelBody=document.getElementById('graph-step-panel-body'),stepPanelTitle=document.getElementById('graph-step-panel-title'),stepPanelViewport=document.getElementById('workflow-graph-viewport'),inspectorHome=inspector?inspector.parentElement:null;
let stepPanelPlacedFor=null;
/* هشدار تغییر ذخیره‌نشده: مقدار فرم هنگام باز شدن مرحله نگه داشته می‌شود و پیش از بستن پنل،
   عوض کردن مرحله یا تعویض نما با مقدار فعلی مقایسه می‌شود. */
let stepBaseline=null,activeStepId=null,draftTimer=null;
const stepPanelDirtyBadge=document.getElementById('graph-step-panel-dirty'),stepPanelDraftNotice=document.getElementById('graph-step-panel-draft');
/* فرم مرحله یک «امضا» دارد: فیلدهای name به ترتیب مقدار. نشان «ذخیره نشده»، هشدارها و پیش‌نویس
   همه از همین یک امضا می‌خوانند. _token و _method کنار گذاشته می‌شوند چون هر درخواست عوض می‌شوند. */
const stepDraftKey='workflow-step-drafts';
let draftStorageOk=true;
function stepValues(){const values={};inspector.querySelectorAll('[name]').forEach(field=>{if(!['_token','_method'].includes(field.name))values[field.name]=field.type==='checkbox'?field.checked:field.value});return values}
function stepSignature(){return JSON.stringify(stepValues())}
function stepPanelDirty(){return stepBaseline!==null&&stepSignature()!==stepBaseline}
/* نوار «پیش‌نویس بازیابی شد» یک جای واحد دارد؛ هر مسیری که پیش‌نویس را پاک یا اعمال می‌کند از همین استفاده می‌کند. */
function toggleDraftNotice(visible){stepPanelDraftNotice?.classList.toggle('d-none',!visible)}
/* نشان «ذخیره نشده» و پرسش پیش از دور ریختن ویرایش، هر دو از همین یک تابع می‌خوانند. */
function syncStepPanelDirty(){const dirty=stepPanelDirty();stepPanelDirtyBadge?.classList.toggle('d-none',!dirty);return !dirty}
/* پیش‌نویس فرم مرحله: هر تغییر در localStorage می‌ماند تا رفرش، بستن مرورگر یا بستن پنل متن تایپ‌شده را پاک نکند.
   پیش‌نویسی که با مقدار سرور یکی است نگه داشته نمی‌شود (مثلاً «دور انداختن» یا برگشت دستی به مقدار اولیه).
   اگر مرورگر ذخیره‌سازی را مسدود کند (فضای کم یا حالت خصوصی)، همان هشدار قبلی برمی‌گردد. */
function stepDrafts(){try{return JSON.parse(localStorage.getItem(stepDraftKey))||{}}catch(error){draftStorageOk=false;return {}}}
function writeStepDrafts(all){try{localStorage.setItem(stepDraftKey,JSON.stringify(all))}catch(error){draftStorageOk=false}}
function clearStepDraft(id){const all=stepDrafts();if(!id||!all[id])return;delete all[id];writeStepDrafts(all)}
/* خروجی می‌گوید ذخیره‌سازی کار کرد یا نه؛ همان چیزی که متن پرسش به آن وابسته است. */
function saveStepDraft(){
  if(!activeStepId)return draftStorageOk;
  if(stepBaseline!==null&&stepSignature()===stepBaseline){clearStepDraft(activeStepId);return draftStorageOk}
  writeStepDrafts({...stepDrafts(),[activeStepId]:{values:stepValues(),saved_at:Date.now()}});
  return draftStorageOk;
}
/* پرسش همیشه می‌آید؛ اول پیش‌نویس ذخیره می‌شود و متن هم همین را می‌گوید. */
function confirmDiscardStepChanges(){if(syncStepPanelDirty())return true;const kept=saveStepDraft();return window.confirm(kept?'تغییرات این مرحله هنوز ذخیره نشده است. پیش‌نویس آن‌ها می‌ماند و دفعهٔ بعد برمی‌گردد. ادامه می‌دهید؟':'تغییرات ذخیره نشدهٔ این مرحله از دست می‌رود. ادامه می‌دهید؟')}
function restoreStepDraft(id){
  const draft=stepDrafts()[id];
  if(!draft||!draft.values){toggleDraftNotice(false);return}
  const before=stepSignature();
  Object.entries(draft.values).forEach(([name,value])=>{const field=inspector.querySelector(`[name="${name}"]`);if(!field)return;if(field.type==='checkbox')field.checked=Boolean(value);else field.value=value});
  configureApprover(inspector,inspector.querySelector('.approver-type')?.value||'',inspector.querySelector('[name="approver_reference_id"]')?.value||'');
  const changed=stepSignature()!==before;
  toggleDraftNotice(changed);
  if(!changed)clearStepDraft(id);
}
/* ترک صفحه یا رفرش با ویرایش ذخیره‌نشده: پیش‌نویس ذخیره می‌شود و هشدار هم می‌آید.
   متن این هشدار را مرورگر می‌نویسد و صفحه نمی‌تواند عوضش کند. */
window.addEventListener('beforeunload',event=>{if(syncStepPanelDirty())return;saveStepDraft();event.preventDefault();event.returnValue=''});
/* فرمی که واقعاً ارسال می‌شود تغییرها را ذخیره می‌کند؛ پیش‌نویس و ذخیرهٔ تأخیری دیگر لازم نیست. */
document.addEventListener('submit',()=>{clearTimeout(draftTimer);clearStepDraft(activeStepId);toggleDraftNotice(false);stepBaseline=null;syncStepPanelDirty()},true);
['input','change'].forEach(type=>inspector?.addEventListener(type,()=>{syncStepPanelDirty();if(!activeStepId)return;clearTimeout(draftTimer);draftTimer=setTimeout(saveStepDraft,250)}));
function canvasViewActive(){return document.getElementById('view-canvas')?.classList.contains('active')===true}
function hideStepPanel(){if(!stepPanel)return true;if(!stepPanel.classList.contains('d-none')&&!confirmDiscardStepChanges())return false;stepPanel.classList.add('d-none');stepPanel.classList.remove('is-collapsed','is-dragging');stepPanelPlacedFor=null;document.querySelectorAll('.workflow-graph-node.selected').forEach(node=>node.classList.remove('selected'));if(inspector&&inspectorHome&&inspector.parentElement!==inspectorHome)inspectorHome.appendChild(inspector);stepBaseline=null;syncStepPanelDirty();return true}
function placeStepPanel(node){if(!stepPanel||!stepPanelViewport||!node)return;const box=stepPanelViewport.getBoundingClientRect(),rect=node.getBoundingClientRect();let left=rect.right-box.left+16;if(left+stepPanel.offsetWidth>box.width)left=rect.left-box.left-stepPanel.offsetWidth-16;left=Math.max(0,Math.min(box.width-stepPanel.offsetWidth,left));const maxTop=Math.min(box.height-stepPanel.offsetHeight,window.innerHeight-box.top-stepPanel.offsetHeight);const top=Math.max(0,Math.min(maxTop,rect.top-box.top));/* ارتفاع هم به فضای دیده‌شدنی پنجره محدود می‌شود تا پنل زیر لبهٔ پایین نرود. */stepPanel.style.maxHeight=Math.max(220,window.innerHeight-16-Math.max(0,box.top)-top)+'px';stepPanel.style.left=left+'px';stepPanel.style.top=top+'px';stepPanel.style.right='auto'}
function openStepPanel(stepId){if(!stepPanel||!inspector)return;stepPanelBody?.appendChild(inspector);stepPanel.classList.remove('d-none','is-collapsed');if(stepPanelTitle)stepPanelTitle.textContent=document.getElementById('inspector-heading')?.textContent||'تنظیم مرحله';document.querySelectorAll('.workflow-graph-node.selected').forEach(node=>node.classList.remove('selected'));const node=stepId?document.querySelector(`.workflow-graph-node[data-step-id="${stepId}"]`):null;if(node)node.classList.add('selected');if(stepPanelPlacedFor!==stepId){placeStepPanel(node);stepPanelPlacedFor=stepId}const toggle=document.getElementById('graph-step-panel-toggle');if(toggle){toggle.textContent='−';toggle.title='جمع کردن';toggle.setAttribute('aria-label','جمع کردن پنل');toggle.setAttribute('aria-expanded','true')}document.dispatchEvent(new CustomEvent('workflow:step-panel-open'))}document.addEventListener('workflow:edge-panel-open',event=>{if(!hideStepPanel())event.preventDefault()});
(function stepPanelControls(){
 if(!stepPanel)return;
 const head=document.getElementById('graph-step-panel-head'),toggle=document.getElementById('graph-step-panel-toggle');
 /* کلیک داخل پنل نباید بوم را بکشد یا انتخاب را پاک کند. */
 stepPanel.addEventListener('pointerdown',event=>event.stopPropagation());
   document.getElementById('graph-step-panel-draft-discard')?.addEventListener('click',()=>{clearStepDraft(activeStepId);const card=document.querySelector('.workflow-step-card.selected');if(card)selectStep(card)});
  document.getElementById('graph-step-panel-close')?.addEventListener('click',()=>hideStepPanel());
 toggle?.addEventListener('click',()=>{const collapsed=stepPanel.classList.toggle('is-collapsed');toggle.textContent=collapsed?'+':'−';toggle.title=collapsed?'باز کردن':'جمع کردن';toggle.setAttribute('aria-label',collapsed?'باز کردن پنل':'جمع کردن پنل');toggle.setAttribute('aria-expanded',collapsed?'false':'true')});
 document.addEventListener('keydown',event=>{if(event.key==='Escape'&&!stepPanel.classList.contains('d-none'))hideStepPanel()});
 let drag=null;
 head?.addEventListener('pointerdown',event=>{
   if(event.button!==0||event.target.closest('button'))return;
   const rect=stepPanel.getBoundingClientRect();
   drag={x:event.clientX-rect.left,y:event.clientY-rect.top};
   stepPanel.classList.add('is-dragging');
   try{head.setPointerCapture(event.pointerId)}catch(error){}
   event.preventDefault();
 });
 head?.addEventListener('pointermove',event=>{
   if(!drag||!stepPanelViewport)return;
   const box=stepPanelViewport.getBoundingClientRect();
   stepPanel.style.left=Math.max(0,Math.min(box.width-stepPanel.offsetWidth,event.clientX-box.left-drag.x))+'px';
   const maxTop=Math.min(box.height-stepPanel.offsetHeight,window.innerHeight-box.top-stepPanel.offsetHeight);
   stepPanel.style.top=Math.max(0,Math.min(maxTop,event.clientY-box.top-drag.y))+'px';
   stepPanel.style.right='auto';
 });
 ['pointerup','pointercancel'].forEach(type=>head?.addEventListener(type,()=>{drag=null;stepPanel.classList.remove('is-dragging')}));
})();
function selectStep(card){if(!card||!inspector)return;const id=card.dataset.stepId;/* رفتن به مرحلهٔ دیگر فرم را از نو پر می‌کند؛ ویرایش فعلی به‌عنوان پیش‌نویس نگه داشته می‌شود. */if(!card.classList.contains('selected')&&!confirmDiscardStepChanges())return;activeStepId=id;document.querySelectorAll('.workflow-step-card.selected').forEach(item=>item.classList.remove('selected'));document.querySelectorAll(`.workflow-step-card[data-step-id="${id}"]`).forEach(item=>item.classList.add('selected'));inspector.classList.remove('d-none');inspectorEmpty?.classList.add('d-none');inspector.action=`${inspector.dataset.updateBase}/${id}`;document.getElementById('inspector-heading').textContent=card.dataset.name;document.getElementById('inspector-name').value=card.dataset.name||'';document.getElementById('inspector-code').value=card.dataset.code||'';document.getElementById('inspector-type').value=card.dataset.type||'approval';document.getElementById('inspector-due').value=card.dataset.dueHours||'';setRejectionChoices(inspector,card.dataset.rejectionActions?card.dataset.rejectionActions.split(','):['terminate']);const inspectorMode=document.getElementById('inspector-approval-mode');if(inspectorMode)inspectorMode.value=card.dataset.approvalMode||'single';document.getElementById('inspector-description').value=card.dataset.description||'';document.getElementById('inspector-required').checked=card.dataset.required==='1';document.getElementById('inspector-active').checked=card.dataset.active==='1';const meta=typeMeta[card.dataset.type]||typeMeta.condition,icon=document.getElementById('inspector-icon');icon.className=`stage-type ${meta.class}`;icon.textContent=meta.icon;configureApprover(inspector,card.dataset.approverType,card.dataset.approverReference);/* در نمای بوم، همان فرم کنارِ خود گره باز می‌شود. */const onCanvas=canvasViewActive();if(onCanvas)openStepPanel(id);stepBaseline=stepSignature();if(onCanvas)restoreStepDraft(id);syncStepPanelDirty()}
   function setRejectionChoices(scope,values){if(!scope)return;const chosen=Array.isArray(values)?values:[values];scope.querySelectorAll('input[name="rejection_actions[]"]').forEach(input=>{input.checked=chosen.includes(input.value)})}
  function openBuilder(preset={}){if(!builder)return;builder.reset();const type=['approval','action'].includes(preset.type)?preset.type:'approval';document.getElementById('builder-name').value=preset.name||'';document.getElementById('builder-type').value=type;document.getElementById('builder-code').value=autoCode(type);document.getElementById('builder-code').dataset.auto='true';document.getElementById('builder-due').value=preset.dueHours||'';setRejectionChoices(builder,preset.rejections||[preset.rejection||'terminate']);const builderMode=document.getElementById('builder-approval-mode');if(builderMode)builderMode.value=preset.approvalMode||'single';document.getElementById('builder-description').value=preset.description||'';configureApprover(builder,preset.approver&&['approval','action'].includes(preset.type)?preset.approver:'direct_manager',preset.reference||'');modal?.show();setTimeout(()=>document.getElementById('builder-name')?.focus(),180)}
 async function saveOrder(){if(!list?.dataset.reorderUrl)return;const ids=Array.from(list.querySelectorAll('.workflow-step-card')).map(card=>Number(card.dataset.stepId));if(!ids.length)return;const response=await fetch(list.dataset.reorderUrl,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify({step_ids:ids})});if(!response.ok)throw new Error('reorder failed');window.location.reload()}
 document.querySelectorAll('.workflow-step-select,.flow-node').forEach(element=>element.addEventListener('click',event=>selectStep(event.currentTarget.closest('.workflow-step-card'))));document.getElementById('new-stage-button')?.addEventListener('click',()=>openBuilder());document.querySelectorAll('.graph-palette-action[data-builder-type]').forEach(item=>{const openFromPalette=()=>openBuilder({type:item.dataset.builderType});item.addEventListener('click',openFromPalette);item.addEventListener('keydown',event=>{if(event.key==='Enter'||event.key===' '){event.preventDefault();openFromPalette()}})});document.querySelectorAll('.quick-suggestion').forEach(button=>button.addEventListener('click',()=>openBuilder({type:button.dataset.type,approver:button.dataset.approver,name:button.dataset.name})));document.querySelectorAll('.approver-type').forEach(select=>select.addEventListener('change',()=>configureApprover(select.closest('form'))));document.querySelectorAll('.employee-reference,.role-reference').forEach(select=>select.addEventListener('change',()=>{if(!select.classList.contains('d-none'))select.closest('form').querySelector('.approver-reference-id').value=select.value}));document.querySelectorAll('.employee-search').forEach(input=>input.addEventListener('input',()=>filterEmployees(input)));document.getElementById('builder-type')?.addEventListener('change',event=>{const code=document.getElementById('builder-code');if(code&&(!code.value||code.dataset.auto==='true')){code.value=autoCode(event.target.value);code.dataset.auto='true'}});document.getElementById('builder-code')?.addEventListener('input',event=>event.target.dataset.auto='false');
 document.querySelectorAll('.view-switch').forEach(button=>button.addEventListener('click',()=>{/* با تغییر ذخیره‌نشده، نما عوض نمی‌شود تا ویرایش از دست نرود. */if(button.dataset.view!=='canvas'&&!hideStepPanel())return;document.querySelectorAll('.view-switch').forEach(item=>item.classList.toggle('active',item===button));document.querySelectorAll('.view-panel').forEach(panel=>panel.classList.toggle('active',panel.id===`view-${button.dataset.view}`));if(button.dataset.view==='canvas'){/* رسمِ خطوط فقط وقتی بوم دیده می‌شود معنا دارد؛ پس با هر ورود به این نما دوباره رسم می‌شود. */document.dispatchEvent(new CustomEvent('workflow:canvas-shown'))}}));document.querySelectorAll('.move-step').forEach(button=>button.addEventListener('click',async event=>{const row=event.currentTarget.closest('.workflow-step-card'),sibling=event.currentTarget.dataset.direction==='up'?row.previousElementSibling:row.nextElementSibling;if(!sibling?.matches('.workflow-step-card'))return;event.currentTarget.disabled=true;if(event.currentTarget.dataset.direction==='up')sibling.before(row);else sibling.after(row);try{await saveOrder()}catch{alert('ترتیب مرحله ذخیره نشد. لطفاً دوباره تلاش کنید.');event.currentTarget.disabled=false}}));document.querySelectorAll('.duplicate-step').forEach(button=>button.addEventListener('click',event=>{const card=event.currentTarget.closest('.workflow-step-card');if(!['approval','action'].includes(card.dataset.type)){alert('مراحل خودکار قدیمی قابل کپی‌کردن نیستند؛ برای طراحی جدید از مرحلهٔ تأیید یا اقدام استفاده کنید.');return}openBuilder({name:`${card.dataset.name} (کپی)`,type:card.dataset.type,approver:card.dataset.approverType,reference:card.dataset.approverReference,dueHours:card.dataset.dueHours,rejections:card.dataset.rejectionActions?card.dataset.rejectionActions.split(','):['terminate'],approvalMode:card.dataset.approvalMode,description:card.dataset.description})}));document.querySelectorAll('.delete-step').forEach(button=>button.addEventListener('click',event=>{const card=event.currentTarget.closest('.workflow-step-card');if(!window.confirm(`مرحله «${card.dataset.name}» حذف شود؟`))return;const form=document.getElementById('delete-stage-form');form.action=`${inspector.dataset.updateBase}/${card.dataset.stepId}`;form.submit()}));
 let dragging=null;canvas?.querySelectorAll('.flow-node[data-step-id]').forEach(node=>{node.addEventListener('dragstart',()=>{dragging=node;node.classList.add('dragging')});node.addEventListener('dragend',()=>{node.classList.remove('dragging');dragging=null});node.addEventListener('dragover',event=>{event.preventDefault();if(!dragging||dragging===node)return;const rect=node.getBoundingClientRect(),connector=node.nextElementSibling;if(event.clientX<rect.left+rect.width/2)node.before(dragging,dragging.nextElementSibling);else connector.after(dragging,dragging.nextElementSibling)})});canvas?.addEventListener('drop',async event=>{event.preventDefault();const ids=Array.from(canvas.querySelectorAll('.flow-node[data-step-id]')).map(node=>Number(node.dataset.stepId));if(!ids.length)return;try{const response=await fetch(canvas.dataset.reorderUrl,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify({step_ids:ids})});if(!response.ok)throw new Error();window.location.reload()}catch{alert('ترتیب جدید ذخیره نشد. لطفاً دوباره تلاش کنید.')}});const first=document.querySelector('.workflow-step-card[data-step-id]');if(first)selectStep(first);
});
</script>
<script>
document.addEventListener('DOMContentLoaded',()=>{
 const viewport=document.getElementById('workflow-graph-viewport'),world=document.getElementById('workflow-graph-canvas'),edges=document.getElementById('workflow-graph-edges');
 if(!viewport||!world||!edges)return;
 const csrf=document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
 const editable=world.dataset.canEdit==='1';
 const state={x:Number(world.dataset.initialX||0),y:Number(world.dataset.initialY||0),zoom:Number(world.dataset.initialZoom||1)};
 const saveState=document.getElementById('graph-save-state');
 let gesture=null,hasMoved=false,saveTimer=null,connectionFrom=null;
 const clamp=(number,min,max)=>Math.max(min,Math.min(max,number));
 const nodeById=id=>world.querySelector(`[data-graph-node-id="${id}"]`);
 const pointFor=(node,side)=>({x:node.offsetLeft+(side==='out'?node.offsetWidth:0),y:node.offsetTop+(node.offsetHeight/2)});
 function paint(){
   /* بوم پنهان است ⇒ offsetLeft همهٔ گره‌ها صفر می‌شود؛ رسم بی‌معناست. */
   if(!world.offsetParent)return;
   world.style.transform=`translate(${state.x}px, ${state.y}px) scale(${state.zoom})`;
   document.getElementById('graph-zoom-reset').textContent=`${Math.round(state.zoom*100)}٪`;
   edges.querySelectorAll('path[data-source]').forEach(path=>{
     const source=nodeById(path.dataset.source),target=nodeById(path.dataset.target);
     if(!source||!target){path.classList.add('d-none');return}
     const from=pointFor(source,'out'),to=pointFor(target,'in'),bend=Math.max(80,Math.abs(to.x-from.x)*.42);
     const line=`M ${from.x} ${from.y} C ${from.x+bend} ${from.y}, ${to.x-bend} ${to.y}, ${to.x} ${to.y}`;path.setAttribute('d',line);edges.querySelector(`path.workflow-graph-edge-hit[data-hit-for="${path.dataset.edgeId}"]`)?.setAttribute('d',line);
     path.setAttribute('marker-end','url(#workflow-graph-arrow)');path.classList.remove('d-none');
   });
   /* خط چین بازگشت: از لبهٔ ورودی مرحله به لبهٔ خروجی مقصد رد، با قوس پایین‌تر تا روی مسیر رفت نیفتد. */
   edges.querySelectorAll('path.workflow-graph-return-edge').forEach(path=>{
     const source=nodeById(path.dataset.returnSource),target=nodeById(path.dataset.returnTarget);
     if(!source||!target){path.classList.add('d-none');return}
     const from=pointFor(source,'in'),to=pointFor(target,'out'),bend=Math.max(90,Math.abs(from.x-to.x)*.45),drop=Math.max(70,Math.abs(from.y-to.y)+70);
     const line=`M ${from.x} ${from.y} C ${from.x-bend} ${from.y+drop}, ${to.x+bend} ${to.y+drop}, ${to.x} ${to.y}`;path.setAttribute('d',line);path.setAttribute('marker-end','url(#workflow-graph-return-arrow)');path.classList.remove('d-none');
   });
 }
 async function persist(){
   if(!editable||!world.dataset.layoutUrl)return;
   if(saveState)saveState.textContent='در حال ذخیره…';
   const nodes=Array.from(world.querySelectorAll('[data-graph-node-id]')).map(node=>({id:Number(node.dataset.graphNodeId),x:Math.round(node.offsetLeft),y:Math.round(node.offsetTop)}));
   try{
     const response=await fetch(world.dataset.layoutUrl,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify({nodes,viewport:{x:Math.round(state.x),y:Math.round(state.y),zoom:Number(state.zoom.toFixed(2))}})});
     if(!response.ok)throw new Error('layout');
     if(saveState)saveState.textContent='چیدمان ذخیره شد';
   }catch{if(saveState)saveState.textContent='ذخیره نشد؛ دوباره تلاش کنید';}
 }
 function queueSave(){clearTimeout(saveTimer);saveTimer=setTimeout(persist,400)}
 function worldPoint(event){const rect=viewport.getBoundingClientRect();return{x:(event.clientX-rect.left-state.x)/state.zoom,y:(event.clientY-rect.top-state.y)/state.zoom}}
 viewport.addEventListener('pointerdown',event=>{
   /* کشیدن بوم از روی ناحیهٔ کلیک یال هم آزاد است؛ کلیک بدون حرکت هنوز به یال می‌رسد. */
   const node=event.target.closest('.workflow-graph-node');
   if(node&&editable){const point=worldPoint(event);gesture={kind:'node',node,offsetX:point.x-node.offsetLeft,offsetY:point.y-node.offsetTop};}
   else gesture={kind:'pan',originX:state.x,originY:state.y,clientX:event.clientX,clientY:event.clientY};
   gesture.startX=event.clientX;gesture.startY=event.clientY;hasMoved=false;
 });
 viewport.addEventListener('pointermove',event=>{
   if(!gesture)return;
   if(!hasMoved){
     if(Math.abs(event.clientX-gesture.startX)+Math.abs(event.clientY-gesture.startY)<3)return;
     hasMoved=true;
     /* capture فقط هنگام کشیدن؛ با capture در pointerdown، رویداد click به viewport
        منتقل می‌شد و کلیک سادهٔ یال هرگز به یال نمی‌رسید. */
     viewport.setPointerCapture?.(event.pointerId);
     /* شروع کشیدن بوم، پنل تنظیم اتصال را می‌بندد تا روی گره‌ها نماند. */
     if(gesture.kind==='pan')closeEdgeInspector();
   }
   if(gesture.kind==='node'){
     const point=worldPoint(event);gesture.node.style.left=`${Math.round(clamp(point.x-gesture.offsetX,20,1900))}px`;gesture.node.style.top=`${Math.round(clamp(point.y-gesture.offsetY,20,1000))}px`;
   }else{state.x=gesture.originX+(event.clientX-gesture.clientX);state.y=gesture.originY+(event.clientY-gesture.clientY);}
   paint();
 });
 viewport.addEventListener('pointerup',event=>{
   if(!gesture)return;
   const node=gesture.kind==='node'?gesture.node:null;if(hasMoved)viewport.releasePointerCapture?.(event.pointerId);gesture=null;
   if(hasMoved)queueSave();
   if(node&&!hasMoved&&!event.target.closest('.graph-port')){const step=node.dataset.stepId;if(step)document.querySelector(`#workflow-list [data-step-id="${step}"] .workflow-step-select`)?.click();}
 });
 viewport.addEventListener('wheel',event=>{event.preventDefault();const next=clamp(state.zoom+(event.deltaY<0?.1:-.1),.55,1.65);if(next===state.zoom)return;state.zoom=next;paint();queueSave()},{passive:false});
 document.getElementById('graph-zoom-in')?.addEventListener('click',()=>{state.zoom=clamp(state.zoom+.1,.55,1.65);paint();queueSave()});
 document.getElementById('graph-zoom-out')?.addEventListener('click',()=>{state.zoom=clamp(state.zoom-.1,.55,1.65);paint();queueSave()});
 document.getElementById('graph-zoom-reset')?.addEventListener('click',()=>{state.x=0;state.y=0;state.zoom=1;paint();queueSave()});
 document.getElementById('graph-add-stage')?.addEventListener('click',()=>document.getElementById('new-stage-button')?.click());
 document.getElementById('graph-add-join')?.addEventListener('click',async()=>{const joinBtn=document.getElementById('graph-add-join');const url=joinBtn?.dataset.nodeUrl;if(!url||joinBtn.dataset.busy==='1')return;joinBtn.dataset.busy='1';try{const response=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify({node_type:'join'})});if(response.ok){window.location.reload();}else{joinBtn.dataset.busy='0';}}catch(err){joinBtn.dataset.busy='0';}});
 async function changeEdge(url,method,body=null){
   const response=await fetch(url,{method,headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:body?JSON.stringify(body):null});
   if(!response.ok){const error=await response.json().catch(()=>null);throw new Error(error?.message||'تغییر اتصال ذخیره نشد.');}
   return response.json().catch(()=>null);
 }
 const edgeInspector=document.getElementById('graph-edge-inspector'),edgeKey=document.getElementById('graph-edge-transition'),edgeLabel=document.getElementById('graph-edge-label'),edgeConditions=document.getElementById('graph-edge-conditions'),edgeConditionTemplate=document.getElementById('graph-edge-condition-template');
 /* هر شرط یک ردیف است؛ همهٔ ردیف‌ها «و» هستند و در قالب {all:[...]} ذخیره می‌شوند. */
 const edgeOperators=['equals','not_equals','greater_than','greater_than_or_equal','less_than','less_than_or_equal','exists','empty'];
 function addConditionRow(rule={}){
   if(!edgeConditions||!edgeConditionTemplate)return null;
   const row=edgeConditionTemplate.content.firstElementChild.cloneNode(true);
   row.querySelector('[data-condition-field]').value=rule.field||'';
   row.querySelector('[data-condition-operator]').value=edgeOperators.includes(rule.operator)?rule.operator:'equals';
   row.querySelector('[data-condition-value]').value=rule.value===null||rule.value===undefined?'':String(rule.value);
   row.querySelector('.graph-edge-condition-remove').addEventListener('click',()=>{
     if(edgeConditions.querySelectorAll('[data-condition-row]').length>1)row.remove();
     else{row.querySelector('[data-condition-field]').value='';row.querySelector('[data-condition-value]').value=''}
   });
   edgeConditions.append(row);
   return row;
 }
 function renderConditionRows(conditions){
   if(!edgeConditions)return;
   edgeConditions.innerHTML='';
   const rules=Array.isArray(conditions?.all)?conditions.all:(conditions&&conditions.field?[conditions]:[]);
   if(rules.length)rules.forEach(rule=>addConditionRow(rule));else addConditionRow();
 }
 function collectConditions(){
   const rules=[];
   edgeConditions?.querySelectorAll('[data-condition-row]').forEach(row=>{
     const field=row.querySelector('[data-condition-field]').value.trim();
     if(!field)return;
     const operator=row.querySelector('[data-condition-operator]').value||'equals';
     const value=row.querySelector('[data-condition-value]').value.trim();
     if(!['exists','empty'].includes(operator)&&!value)throw new Error('برای این عملگر، مقدار شرط لازم است.');
     rules.push({field,operator,value});
   });
   if(!rules.length)return null;
   return rules.length===1?rules[0]:{all:rules};
 }
 function selectEdgeTab(name){
   document.querySelectorAll('[data-edge-tab]').forEach(button=>{
     const active=button.dataset.edgeTab===name;
     button.classList.toggle('is-active',active);
     button.setAttribute('aria-selected',active?'true':'false');
   });
   document.querySelectorAll('[data-edge-panel]').forEach(panel=>panel.classList.toggle('d-none',panel.dataset.edgePanel!==name));
 }
 document.querySelectorAll('[data-edge-tab]').forEach(button=>button.addEventListener('click',()=>selectEdgeTab(button.dataset.edgeTab)));
 let selectedEdge=null;function distanceToPath(path,point){const length=path.getTotalLength();if(!length)return Infinity;const steps=Math.max(24,Math.min(400,Math.round(length/4)));let best=Infinity;for(let i=0;i<=steps;i++){const p=path.getPointAtLength(length*i/steps),distance=Math.hypot(p.x-point.x,p.y-point.y);if(distance<best)best=distance}return best}function edgeAtPoint(event){const stack=document.elementsFromPoint(event.clientX,event.clientY),top=stack[0];if(top&&top.closest&&(top.closest('.workflow-graph-node')||top.closest('.graph-edge-inspector')))return null;const point=worldPoint(event),candidates=new Map();stack.forEach(element=>{if(!element.closest)return;const hit=element.closest('.workflow-graph-edge-hit'),visual=element.closest('.workflow-graph-edge');if(!hit&&!visual)return;const path=visual||edges.querySelector(`.workflow-graph-edge[data-edge-id="${hit.dataset.hitFor}"]`);if(path&&!candidates.has(path))candidates.set(path,distanceToPath(path,point))});if(!candidates.size)return null;return [...candidates.entries()].sort((first,second)=>first[1]-second[1])[0][0]}
 function selectEdge(edge){
   /* پنل مرحله و پنل اتصال هم‌زمان باز نمی‌شوند. اگر پنل مرحله تغییر ذخیره‌نشده داشته باشد
      و کاربر انصراف بدهد، انتخاب یال هم انجام نمی‌شود. */
   if(document.dispatchEvent(new CustomEvent('workflow:edge-panel-open',{cancelable:true}))===false)return;
   if(!edgeInspector||!edge)return;
   edges.querySelectorAll('.workflow-graph-edge.selected').forEach(item=>item.classList.remove('selected'));
   edge.classList.add('selected');selectedEdge=edge;
   edgeKey.value=edge.dataset.transitionKey||'';
   edgeLabel.value=edge.dataset.edgeLabel||'';
   let conditions=null;
   try{conditions=edge.dataset.conditions?JSON.parse(edge.dataset.conditions):null}catch{conditions=null}
   renderConditionRows(conditions);
   selectEdgeTab('route');
   edgeInspector.classList.remove('d-none');
   restoreEdgeInspectorState();
   fitEdgeInspector();
 }
 /* پنل بلندتر از فضای دیده رو نمی‌شود: بلندی‌اش به فاصلهٔ تا پایین پنجره محدود می‌شود تا دکمهٔ ذخیره همیشه در دید بماند. */
 function fitEdgeInspector(){
   if(!edgeInspector||edgeInspector.classList.contains('d-none'))return;
   const box=viewport.getBoundingClientRect(),top=parseFloat(edgeInspector.style.top)||0;
   const available=Math.round(window.innerHeight-(box.top+top)-14);
   edgeInspector.style.maxHeight=Math.max(260,Math.min(Math.round(box.height-28),available))+'px';
 }
 window.addEventListener('resize',fitEdgeInspector);
 function closeEdgeInspector(){
   edgeInspector?.classList.add('d-none');
   selectedEdge?.classList.remove('selected');
   selectedEdge=null;
 }
 /* جای پنل و حالت جمع‌شدن در localStorage می‌مانند تا با رفرش به بالا-راست برنگردد. */
 const inspectorStorageKey='workflow-edge-inspector-prefs';
 function inspectorPrefs(){try{return JSON.parse(localStorage.getItem(inspectorStorageKey))||{}}catch(error){return {}}}
 function saveInspectorPrefs(patch){try{localStorage.setItem(inspectorStorageKey,JSON.stringify({...inspectorPrefs(),...patch}))}catch(error){}}
 function clampInspectorPosition(left,top){
   const box=viewport.getBoundingClientRect();
   const maxTop=Math.min(box.height-edgeInspector.offsetHeight,window.innerHeight-box.top-edgeInspector.offsetHeight);
   return {left:Math.max(0,Math.min(box.width-edgeInspector.offsetWidth,left)),top:Math.max(0,Math.min(maxTop,top))};
 }
 function setEdgeInspectorCollapsed(collapsed,persist=true){
   if(!edgeInspector)return;
   edgeInspector.classList.toggle('is-collapsed',collapsed);
   const toggle=document.getElementById('graph-edge-inspector-toggle');
   if(toggle){
     toggle.textContent=collapsed?'+':'−';
     toggle.title=collapsed?'باز کردن':'جمع کردن';
     toggle.setAttribute('aria-label',collapsed?'باز کردن پنل':'جمع کردن پنل');
     toggle.setAttribute('aria-expanded',collapsed?'false':'true');
   }
   if(persist)saveInspectorPrefs({collapsed});
 }
 function restoreEdgeInspectorState(){
   if(!edgeInspector)return;
   const prefs=inspectorPrefs();
   setEdgeInspectorCollapsed(prefs.collapsed===true,false);
   if(Number.isFinite(prefs.left)&&Number.isFinite(prefs.top)){
     const position=clampInspectorPosition(prefs.left,prefs.top);
     edgeInspector.style.left=position.left+'px';edgeInspector.style.top=position.top+'px';edgeInspector.style.right='auto';
   }
 }
 edgeInspector?.addEventListener('click',event=>event.stopPropagation());
 edgeInspector?.addEventListener('pointerdown',event=>event.stopPropagation());
document.addEventListener('workflow:step-panel-open',()=>{if(edgeInspector&&!edgeInspector.classList.contains('d-none'))closeEdgeInspector()});

 document.getElementById('graph-edge-inspector-close')?.addEventListener('click',closeEdgeInspector);
 /* نوار عنوان هم دستهٔ کشیدن پنل است تا از روی گره‌های بالا-راست بوم کنار برود. */
 (function edgeInspectorDrag(){
   const head=document.getElementById('graph-edge-inspector-head');
   document.getElementById('graph-edge-inspector-toggle')?.addEventListener('click',()=>setEdgeInspectorCollapsed(!edgeInspector.classList.contains('is-collapsed')));
   if(!edgeInspector||!head)return;
   let drag=null;
   head.addEventListener('pointerdown',event=>{
     if(event.button!==0||event.target.closest('button'))return;
     const rect=edgeInspector.getBoundingClientRect();
     drag={x:event.clientX-rect.left,y:event.clientY-rect.top,moved:false};
     edgeInspector.classList.add('is-dragging');
     try{head.setPointerCapture(event.pointerId)}catch(error){}
     event.preventDefault();
   });
   head.addEventListener('pointermove',event=>{
     if(!drag)return;
     const box=viewport.getBoundingClientRect();
     const position=clampInspectorPosition(event.clientX-box.left-drag.x,event.clientY-box.top-drag.y);
     edgeInspector.style.left=position.left+'px';edgeInspector.style.top=position.top+'px';edgeInspector.style.right='auto';
     drag.moved=true;
   });
   ['pointerup','pointercancel'].forEach(type=>head.addEventListener(type,()=>{
     if(!drag)return;
     const moved=drag.moved;drag=null;edgeInspector.classList.remove('is-dragging');
     if(moved){saveInspectorPrefs({left:parseFloat(edgeInspector.style.left)||0,top:parseFloat(edgeInspector.style.top)||0});fitEdgeInspector()}
   }));
 })();
 document.getElementById('graph-edge-save')?.addEventListener('click',async()=>{
   if(!selectedEdge)return;
   try{
     const conditions=collectConditions();
     await changeEdge(`${world.dataset.edgeBaseUrl}/${selectedEdge.dataset.edgeId}`,'PATCH',{transition_key:edgeKey.value.trim(),label:edgeLabel.value.trim(),conditions});
     window.location.reload();
   }catch(error){alert(error.message)}
 });
 document.getElementById('graph-edge-add-condition')?.addEventListener('click',()=>addConditionRow());
 document.getElementById('graph-edge-delete')?.addEventListener('click',async()=>{
   if(!selectedEdge||!window.confirm('این اتصال از نقشهٔ فرآیند حذف شود؟'))return;
   try{await changeEdge(`${world.dataset.edgeBaseUrl}/${selectedEdge.dataset.edgeId}`,'DELETE');window.location.reload()}catch(error){alert(error.message)}
 });
 viewport.addEventListener('click',async event=>{
   const output=event.target.closest('.graph-port-out'),input=event.target.closest('.graph-port-in'),edge=edgeAtPoint(event);
   if(edge&&editable){
     selectEdge(edge);
     return;
   }
   /* کلیک روی گره یا فضای خالی بوم پنل را می‌بندد تا کلیک گرهٔ زیرش را نبندد. */
   if(!output&&!input)closeEdgeInspector();
   if(output&&editable){
     connectionFrom=output.closest('.workflow-graph-node');
     world.querySelectorAll('.connection-source').forEach(node=>node.classList.remove('connection-source'));
     connectionFrom.classList.add('connection-source');
     if(saveState)saveState.textContent='اکنون ورودی گره مقصد را انتخاب کنید';
     return;
   }
   if(input&&editable&&connectionFrom){
     const target=input.closest('.workflow-graph-node');
     try{const result=await changeEdge(world.dataset.edgeUrl,'POST',{source_node_id:Number(connectionFrom.dataset.graphNodeId),target_node_id:Number(target.dataset.graphNodeId)});if(result?.auto_branch_key)alert(`این گره یک مسیر پیش‌فرض دارد؛ اتصال جدید با کلید شاخهٔ «${result.transition_key}» ذخیره شد. برای برچسب یا شرط، روی همان خط بزنید.`);window.location.reload()}catch(error){alert(error.message);if(saveState)saveState.textContent='اتصال ذخیره نشد';}
     finally{world.querySelectorAll('.connection-source').forEach(node=>node.classList.remove('connection-source'));connectionFrom=null;}
   }
 });
 /* اندازهٔ بوم تنها منبع حقیقت برای رسم یال‌هاست: با نمایش/پنهان‌شدن بوم
    (تعویض نما) یا تغییر اندازهٔ پنجره، مرورگر مشاهدهٔ تازه می‌دهد و رسم تکرار می‌شود. */
 new ResizeObserver(()=>paint()).observe(world);
 /* بوم هنگام بارگذاری پنهان است و تا اولین حرکت رسم نمی‌شد؛ ورود به نما دوباره رسم می‌کند. */
 document.addEventListener('workflow:canvas-shown',()=>paint());
});
</script>
@endif
@endsection
