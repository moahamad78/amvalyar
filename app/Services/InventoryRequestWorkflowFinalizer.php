<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\InventoryRequest;
use App\Models\InventoryRequestAllocation;
use App\Models\WorkflowInstance;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InventoryRequestWorkflowFinalizer
{
    /**
     * A rejected inventory workflow must free its reservations and close the
     * request. Without this the request stays "in approval" forever and its
     * reserved assets can never be allocated to another request.
     */
    public function finalizeRejected(WorkflowInstance $instance): void
    {
        if ($instance->subject_type !== InventoryRequest::class) {
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Only a final rejection
        |--------------------------------------------------------------------------
        |
        | این سرویس فقط از داخل finishRejected فراخوانی می‌شود؛ همان‌جا نمونه
        | قفل و به وضعیت «ردشده» رسیده است. بازخوانی دوبارهٔ نمونه فقط یک
        | کوئری اضافه بود و در صورت نمونهٔ کهنه، کل رد گردش را برمی‌گرداند.
        */

        if ($instance->status !== 'rejected' || $instance->current_step_id !== null) {
            throw ValidationException::withMessages([
                'workflow' => 'گردش کار درخواست کالا در وضعیت ردشدهٔ نهایی نیست.',
            ]);
        }

        if ($instance->subject_id === null) {
            throw ValidationException::withMessages([
                'request' => 'شناسه درخواست کالای مرتبط با گردش کار موجود نیست.',
            ]);
        }

        DB::transaction(function () use ($instance): void {
            $inventoryRequest = InventoryRequest::withoutGlobalScopes()
                ->whereKey($instance->subject_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $inventoryRequest->company_id !== (int) $instance->company_id) {
                throw ValidationException::withMessages([
                    'request' => 'شرکت درخواست کالا با گردش کار مطابقت ندارد.',
                ]);
            }

            if (
                $inventoryRequest->workflow_instance_id === null
                || (int) $inventoryRequest->workflow_instance_id !== (int) $instance->id
            ) {
                throw ValidationException::withMessages([
                    'request' => 'گردش کار متصل به درخواست کالا معتبر نیست.',
                ]);
            }

            if ($inventoryRequest->status === 'rejected') {
                return;
            }

            if ($inventoryRequest->status !== 'in_approval') {
                throw ValidationException::withMessages([
                    'request' => 'درخواست کالا در وضعیت قابل ردشدن نیست.',
                ]);
            }

            InventoryRequestAllocation::withoutGlobalScopes()
                ->where('inventory_request_id', $inventoryRequest->id)
                ->whereIn('status', ['reserved', 'approved'])
                ->whereNull('delivered_at')
                ->update([
                    'status' => 'released',
                    'released_at' => now(),
                ]);

            $inventoryRequest->update([
                'status' => 'rejected',
                'rejected_at' => now(),
            ]);
        });
    }
}
