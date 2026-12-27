<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\WorkflowRequest;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowInstance;
use App\Services\AuditLogService;
use App\Services\WorkflowGraphDesignerService;
use App\Services\WorkflowReadinessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class WorkflowController extends Controller
{
    public function index(
        Request $request
    ): View {

        $query =
            Workflow::query()
                ->with('company')
                ->withCount('steps')
                ->orderBy('process_type')
                ->orderBy('name');


        if (
            $request->user()->isSuperAdmin()
            &&
            $request->filled('company_id')
        ) {

            $query->where(
                'company_id',
                $request->integer('company_id')
            );
        }


        if (
            $request->filled('process_type')
        ) {

            $query->where(
                'process_type',
                $request->string(
                    'process_type'
                )->toString()
            );
        }


        $workflows =
            $query->get();


        $companies =
            $request->user()->isSuperAdmin()

                ? Company::query()
                    ->orderBy('name')
                    ->get([
                        'id',
                        'name',
                        'code',
                    ])

                : collect();


        return view(
            'workflows.index',
            compact(
                'workflows',
                'companies'
            )
        );
    }


    public function create(
        Request $request
    ): View {

        $companies =
            $request->user()->isSuperAdmin()

                ? Company::query()
                    ->orderBy('name')
                    ->get([
                        'id',
                        'name',
                        'code',
                    ])

                : collect();


        return view(
            'workflows.create',
            compact('companies')
        );
    }


    public function store(
        WorkflowRequest $request,
        AuditLogService $auditLogService
    ): RedirectResponse {

        $data =
            $request->validated();


        if (
            !$request->user()->isSuperAdmin()
        ) {

            $data['company_id'] =
                $request->user()->company_id;
        }


        // A newly-created design cannot be valid before it has stages. Keep it
        // as a draft and make publication an explicit, checked action.
        $data['is_active'] = false;

        // A draft must never displace the workflow currently used by requests.
        // Default selection is intentionally handled only when publishing.
        $data['is_default'] = false;

        $data['created_by'] =
            $request->user()->id;

        $data['updated_by'] =
            $request->user()->id;


        $workflow =
            DB::transaction(
                function () use ($data): Workflow {

                    if (
                        $data['is_default']
                    ) {

                        Workflow::query()
                            ->where(
                                'company_id',
                                $data['company_id']
                            )
                            ->where(
                                'process_type',
                                $data['process_type']
                            )
                            ->update([
                                'is_default' =>
                                    false,
                            ]);
                    }


                    return Workflow::query()
                        ->create($data);
                }
            );


        $auditLogService->log(
            action:
                'workflow.created',

            subject:
                $workflow,

            newValues:
                $workflow->only([
                    'company_id',
                    'name',
                    'code',
                    'process_type',
                    'is_active',
                    'is_default',
                    'version',
                ]),

            description:
                'ایجاد گردش کاری - '
                . $workflow->name,

            request:
                $request
        );


        return redirect()
            ->route(
                'workflows.edit',
                $workflow
            )
            ->with(
                'success',
                'پیش‌نویس گردش‌کار ساخته شد. مراحل را تعریف و سپس از کنترل آمادگی منتشر کنید.'
            );
    }


    public function edit(
        Request $request,
        Workflow $workflow,
        WorkflowReadinessService $workflowReadinessService,
        WorkflowGraphDesignerService $workflowGraphDesignerService
    ): View {

        $this->ensureVisible(
            $request->user(),
            $workflow
        );


        $workflow->load([
            'steps',
            'company',
        ]);


        $instanceSummary =
            WorkflowInstance::withoutGlobalScopes()
                ->where('workflow_id', $workflow->id)
                ->selectRaw("count(*) as total")
                ->selectRaw("sum(case when status = 'pending' then 1 else 0 end) as pending")
                ->selectRaw("sum(case when status = 'completed' then 1 else 0 end) as completed")
                ->selectRaw("sum(case when status = 'rejected' then 1 else 0 end) as rejected")
                ->first();

        $recentInstances =
            WorkflowInstance::withoutGlobalScopes()
                ->where('workflow_id', $workflow->id)
                ->with('currentStep')
                ->latest('started_at')
                ->limit(5)
                ->get([
                    'id',
                    'workflow_id',
                    'status',
                    'current_step_id',
                    'started_at',
                    'completed_at',
                    'rejected_at',
                ]);


        $employees =
            Employee::withoutGlobalScopes()
                ->where(
                    'company_id',
                    $workflow->company_id
                )
                ->where(
                    'is_active',
                    true
                )
                ->orderBy(
                    'display_name'
                )
                ->get([
                    'id',
                    'company_id',
                    'personnel_code',
                    'display_name',
                    'job_title',
                    'user_id',
                ]);


        $roles =
            Role::query()
                ->orderBy(
                    'name'
                )
                ->get([
                    'id',
                    'name',
                ]);

        $designReadiness =
            $workflowReadinessService->evaluate($workflow);

        $workflowGraph =
            $workflowGraphDesignerService->designFor($workflow);
        $graphValidation =
            $workflowGraphDesignerService->validate($workflow);


        return view(
            'workflows.edit',
            compact(
                'workflow',
                'employees',
                'roles',
                'instanceSummary',
                'recentInstances',
                'designReadiness',
                'workflowGraph',
                'graphValidation'
            )
        );
    }


    public function update(
        WorkflowRequest $request,
        Workflow $workflow,
        AuditLogService $auditLogService
    ): RedirectResponse {

        $this->ensureVisible(
            $request->user(),
            $workflow
        );


        $oldValues =
            $workflow->only([
                'name',
                'code',
                'process_type',
                'description',
                'is_active',
                'is_default',
                'version',
            ]);


        $data =
            $request->validated();

        unset(
            $data['company_id']
        );


        // Publishing is deliberately a separate, validated operation. Do not
        // trust regular edit payloads for lifecycle state, even if a caller
        // modifies the form in their browser.
        $data['is_active'] = $workflow->is_active;
        $data['is_default'] = $workflow->is_default;

        $data['updated_by'] =
            $request->user()->id;


        DB::transaction(
            function () use (
                $workflow,
                $data
            ): void {

                $workflow->update(array_merge($data, [
                    'version' => ((int) $workflow->version) + 1,
                ]));
            }
        );


        $workflow->refresh();


        $auditLogService->log(
            action:
                'workflow.updated',

            subject:
                $workflow,

            oldValues:
                $oldValues,

            newValues:
                $workflow->only([
                    'name',
                    'code',
                    'process_type',
                    'description',
                    'is_active',
                    'is_default',
                    'version',
                ]),

            description:
                'ویرایش گردش کاری - '
                . $workflow->name,

            request:
                $request
        );


        return back()->with(
            'success',
            'تنظیمات گردش کاری ذخیره شد.'
        );
    }


    public function duplicateDraft(
        Request $request,
        Workflow $workflow,
        AuditLogService $auditLogService
    ): RedirectResponse {

        $this->ensureVisible($request->user(), $workflow);

        $workflow->load('steps');

        $copy = DB::transaction(function () use ($request, $workflow): Workflow {
            $baseCode = mb_substr($workflow->code, 0, 87).'-DRAFT';
            $code = $baseCode;
            $suffix = 2;

            while (Workflow::withoutGlobalScopes()
                ->where('company_id', $workflow->company_id)
                ->where('code', $code)
                ->exists()) {
                $code = mb_substr($baseCode, 0, 96).'-'.$suffix;
                $suffix++;
            }

            $copy = Workflow::withoutGlobalScopes()->create([
                'company_id' => $workflow->company_id,
                'name' => mb_substr($workflow->name, 0, 238).' — پیش‌نویس',
                'code' => $code,
                'process_type' => $workflow->process_type,
                'description' => $workflow->description,
                'is_active' => false,
                'is_default' => false,
                'version' => 1,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            foreach ($workflow->steps as $step) {
                $copy->steps()->create($step->only([
                    'name',
                    'code',
                    'step_type',
                    'approver_type',
                    'approver_reference_id',
                    'sort_order',
                    'is_required',
                    'is_active',
                    'rejection_action',
                    'due_hours',
                    'conditions',
                    'settings',
                    'description',
                ]));
            }

            return $copy;
        });

        $auditLogService->log(
            action: 'workflow.draft.duplicated',
            subject: $copy,
            newValues: [
                'source_workflow_id' => $workflow->id,
                'copied_steps' => $copy->steps()->count(),
                'is_active' => false,
            ],
            description: 'ایجاد پیش‌نویس از گردش‌کار «'.$workflow->name.'»',
            request: $request
        );

        return redirect()
            ->route('workflows.edit', $copy)
            ->with('success', 'پیش‌نویس مستقل ساخته شد؛ تغییرات آن تا زمان انتشار روی درخواست‌های جدید اثر ندارد.');
    }


    public function publish(
        Request $request,
        Workflow $workflow,
        AuditLogService $auditLogService,
        WorkflowReadinessService $workflowReadinessService
    ): RedirectResponse {

        $this->ensureVisible($request->user(), $workflow);
        $workflowReadinessService->assertPublishable($workflow->fresh(['steps']));

        $hasGraph = $workflow->graphNodes()->exists();

        if ($hasGraph) {
            $graphValidation = app(WorkflowGraphDesignerService::class)->validate($workflow->fresh());

            if (!$graphValidation['ready']) {
                throw ValidationException::withMessages([
                    'workflow' => 'بوم طراحی هنوز آمادهٔ انتشار نیست: '.implode(' ', $graphValidation['blockers']),
                ]);
            }
        }

        DB::transaction(function () use ($request, $workflow, $hasGraph): void {
            $makeDefault = $request->boolean('make_default');

            if ($makeDefault) {
                Workflow::withoutGlobalScopes()
                    ->where('company_id', $workflow->company_id)
                    ->where('process_type', $workflow->process_type)
                    ->whereKeyNot($workflow->id)
                    ->update(['is_default' => false]);
            }

            $workflow->update([
                'is_active' => true,
                'is_default' => $makeDefault || $workflow->is_default,
                'designer_mode' => $hasGraph ? 'graph' : $workflow->designer_mode,
                'published_at' => now(),
                'published_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
                'version' => ((int) $workflow->version) + 1,
            ]);
        });

        $workflow->refresh();

        $auditLogService->log(
            action: 'workflow.published',
            subject: $workflow,
            newValues: $workflow->only([
                'is_active', 'is_default', 'designer_mode', 'published_at', 'published_by', 'graph_revision', 'version',
            ]),
            description: 'انتشار گردش‌کار «'.$workflow->name.'» برای درخواست‌های جدید',
            request: $request
        );

        return redirect()
            ->route('workflows.edit', $workflow)
            ->with('success', 'گردش‌کار با کنترل آمادگی منتشر شد. درخواست‌های در حال اجرا نسخهٔ قبلی خود را حفظ می‌کنند.');
    }


    public function destroy(
        Request $request,
        Workflow $workflow,
        AuditLogService $auditLogService
    ): RedirectResponse {

        $this->ensureVisible(
            $request->user(),
            $workflow
        );


        if ($workflow->is_default) {

            return redirect()
                ->route('workflows.index')
                ->with(
                    'error',
                    'گردش‌کار پیش‌فرض قابل حذف نیست؛ ابتدا گردش‌کار پیش‌فرض دیگری تعیین کنید.'
                );
        }


        $hasPendingInstances =
            WorkflowInstance::withoutGlobalScopes()
                ->where(
                    'workflow_id',
                    $workflow->id
                )
                ->where(
                    'status',
                    'pending'
                )
                ->exists();


        if ($hasPendingInstances) {

            return redirect()
                ->route('workflows.index')
                ->with(
                    'error',
                    'این گردش‌کار درخواست در حال اجرا دارد و قابل حذف نیست؛ ابتدا آن‌ها را تعیین تکلیف کنید.'
                );
        }


        $oldValues =
            $workflow->only([
                'company_id',
                'name',
                'code',
                'process_type',
                'is_active',
                'is_default',
                'version',
            ]);


        $auditLogService->log(
            action:
                'workflow.deleted',

            subject:
                $workflow,

            oldValues:
                $oldValues,

            description:
                'حذف گردش کاری - '
                . $workflow->name,

            request:
                $request
        );


        $workflow->delete();


        return redirect()
            ->route('workflows.index')
            ->with(
                'success',
                'گردش کاری حذف شد.'
            );
    }


    private function ensureVisible(
        User $user,
        Workflow $workflow
    ): void {

        if ($user->isSuperAdmin()) {
            return;
        }


        if (
            (int) $user->company_id
            !==
            (int) $workflow->company_id
        ) {
            abort(404);
        }
    }
}
